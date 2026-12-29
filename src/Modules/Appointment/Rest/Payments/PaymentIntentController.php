<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Payments;

use MinPin\Core\ActivityLog\ActivityLogger;
use MinPin\Core\ActivityLog\ActivityNote;
use MinPin\Core\Contracts\AcceptsPaymentCode;
use MinPin\Core\Contracts\CapturesOnServer;
use MinPin\Core\Contracts\EventDispatcherInterface;
use MinPin\Core\Contracts\PaymentGatewayDescriptor;
use MinPin\Core\Contracts\PaysOnAnotherPage;
use MinPin\Core\Contracts\ReportsGatewayMode;
use MinPin\Core\Database\TransactionRunner;
use MinPin\Core\Log;
use MinPin\Core\Payments\GatewayRegistry;
use MinPin\Core\Payments\GatewayRejectedException;
use MinPin\Core\Payments\IntentResult;
use MinPin\Core\Payments\OfflineGateway;
use MinPin\Core\Payments\OfflinePayments;
use MinPin\Core\Payments\Payment;
use MinPin\Core\Payments\PaymentRepository;
use MinPin\Core\Payments\PaymentService;
use MinPin\Core\Payments\PublicGatewayPolicy;
use MinPin\Core\Security\ClientIpResolver;
use MinPin\Core\Security\HmacTokenIssuer;
use MinPin\Core\Security\HmacVerifyResult;
use MinPin\Core\Security\IdempotencyClaim;
use MinPin\Core\Security\IdempotencyStore;
use MinPin\Core\Security\RateLimiter;
use MinPin\Core\Security\TrustedProxies;
use MinPin\Core\Enums\PaymentStatus;
use MinPin\Core\ValueObjects\Money;
use MinPin\Modules\Appointment\BookingService\BookingBefore;
use MinPin\Modules\Appointment\Entities\Booking;
use MinPin\Modules\Appointment\Enums\BookingStatus;
use MinPin\Modules\Appointment\Payments\BookingPayability;
use MinPin\Modules\Appointment\Payments\PaymentItems;
use MinPin\Modules\Appointment\Payments\PaymentReturnUrl;
use MinPin\Modules\Appointment\Repositories\BookingRepository;
use MinPin\WordPress\Rest\CapChecker;
use MinPin\WordPress\Rest\ErrorFactory;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * PaymentIntentController — POST /minpin/v1/payments/intent
 *
 * Creates a gateway-specific payment intent for a booking. Supports two flows:
 *
 * ## Admin / authenticated flow
 *   - `current_user_can('minpin_manage_payments')` — no token required.
 *   - Params: booking_id, gateway, amount, currency.
 *
 * ## Public HMAC-token flow
 *   - Unauthenticated caller provides a valid token (issued via GET /bookings/public/{uid}/payment-token).
 *   - Params: token, gateway. amount, currency and booking_id are refused.
 *   - payment_code: a one-time code of the card, only for a gateway that AcceptsPaymentCode. A secret:
 *     never stored or logged, not even as a part of the idempotency fingerprint.
 *   - return_page: the page of the form, for a gateway that PaysOnAnotherPage (PaymentReturnUrl).
 *   - Booking context and amount extracted from token claims.
 *
 * Processing:
 *   1. Stateless token checks (signature, expiry, action claim) → 401 before anything
 *      is written.
 *   2. Claim an idempotency key. It is derived from the HMAC payment token (a natural,
 *      single-use key the public form re-sends verbatim on a retry) or, in the admin flow
 *      only, from an `Idempotency-Key` header. A replay returns the original response
 *      with `Idempotency-Replayed: true` instead of buying a second gateway intent.
 *   3. Atomically consume the token BEFORE any side effect (consumeAtomic → 409 if
 *      already used). This closes the TOCTOU race where two requests both pass verify().
 *   4. Resolve gateway from GatewayRegistry → 404 if not found.
 *   5. Resolve booking from DB → 404 if not found.
 *   6. Determine amount & currency, create a pending Payment row.
 *   7. Call gateway->createIntent(Payment, options) → IntentResult.
 *   8. Return {payment_id, gateway_intent_id, gateway_payload}.
 *
 *   Failures before step 7 release the claim (nothing exists remotely, a retry may run
 *   again). From step 7 on an intent may exist gateway-side, so the answer — success or
 *   502 — is recorded under the key and a retry with the same key gets the same answer.
 *   The token stays consumed in every case (prevents replay of partial failures).
 *
 * Error codes:
 *   minpin_token_invalid       — 401  malformed/tampered token
 *   minpin_token_expired       — 401  expired token
 *   minpin_token_used          — 409  single-use enforcement
 *   minpin_idempotency_in_progress — 409  same key already being processed
 *   minpin_idempotency_conflict    — 422  same key, different amount/booking/currency/gateway
 *   minpin_gateway_not_registered — 404  gateway id not in registry
 *   minpin_booking_not_found   — 404  booking_id or uid does not resolve
 *   minpin_too_many_payment_attempts — 429  many failed attempts of this booking or this address
 *   minpin_payment_code_not_accepted — 400  the gateway does not take one-time codes
 *   minpin_intent_failed       — 502  gateway createIntent() threw; outcome_unknown: money may have moved
 *
 * Spec §4.1, §4.4, plan §Task 55.
 *
 */
class PaymentIntentController extends WP_REST_Controller
{
    private const MANAGE_CAP = 'minpin_manage_payments';

    /** Token flow: attempts per minute per client IP. The token itself is single-use. */
    private const IP_LIMIT  = 10;
    private const IP_WINDOW = 60;

    /** Token flow: a day of one address. A customer needs a few attempts, a tester of stolen cards hundreds. */
    private const DAY_ATTEMPTS = 100;
    private const DAY_DECLINES = 20;
    private const DAY          = 86400;

    /** So many failed attempts of one booking within an hour, then it waits until the hour is over. */
    private const BOOKING_DECLINES = 5;
    private const DECLINES_WINDOW  = 3600;

    /** A repeated click continues the open attempt this long, while there is still time to approve and capture it. */
    private const REUSE_SECONDS = 900;

    /** With a token these come only from its signed claims. */
    private const TOKEN_ONLY_CLAIMS = ['amount', 'currency', 'booking_id'];

    /** One-time codes of payment services are printable and far shorter. */
    private const PAYMENT_CODE = '/^[\x21-\x7e]{1,1024}$/D';

    private readonly PublicGatewayPolicy $publicGateways;

    /** How long a created intent stays replayable. Matches CouponsValidateController. */
    private const IDEMPOTENCY_TTL = 24 * 3600;

    public function __construct(
        private readonly BookingRepository $bookingRepo,
        private readonly PaymentRepository $paymentRepo,
        private readonly GatewayRegistry   $gatewayRegistry,
        private readonly HmacTokenIssuer   $hmacIssuer,
        private readonly CapChecker        $capChecker,
        private readonly IdempotencyStore  $idempotencyStore,
        private readonly TransactionRunner $tx,
        private readonly BookingPayability $payability,
        private readonly RateLimiter       $rateLimiter,
        private readonly ClientIpResolver  $ipResolver,
        private readonly TrustedProxies    $trustedProxies,
        private readonly PaymentService    $paymentService,
        private readonly ?ActivityLogger   $log = null,
        private readonly ?EventDispatcherInterface $events = null,
        private readonly ?PaymentItems $items = null,
    ) {
        $this->publicGateways = new PublicGatewayPolicy($gatewayRegistry);
        $this->namespace = 'minpin/v1';
        $this->rest_base = 'payments';
    }

    public function register_routes(): void
    {
        register_rest_route($this->namespace, '/' . $this->rest_base . '/intent', [
            [
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'create_intent'],
                'permission_callback' => '__return_true', // auth handled inside create_intent
                'args'                => $this->intent_args(),
            ],
        ]);
    }

    // -----------------------------------------------------------------------
    // POST /payments/intent
    // -----------------------------------------------------------------------

    public function create_intent(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $token     = $request->get_param('token');
        // A scoped user takes the token flow even with the capability:
        // the admin flow creates an intent for any booking on the site.
        $isAdmin   = $this->capChecker->can(self::MANAGE_CAP)
            && !(new \MinPin\Modules\Appointment\Scope\UnscopedSurfaceGate($this->capChecker))->isScopedUser();
        $tokenFlow = ($token !== null && $token !== '');

        // Require either admin cap or a token
        if (!$isAdmin && !$tokenFlow) {
            return ErrorFactory::insufficientCapability(self::MANAGE_CAP);
        }
        $refused = $this->refusePaymentCode($request, $tokenFlow);
        if ($refused !== null) {
            return $refused;
        }

        // ------------------------------------------------------------------
        // 1. Stateless token checks — signature, expiry, action. Nothing is written
        //     for a forged or expired token, and an expired token can no longer read
        //     a cached replay.
        // ------------------------------------------------------------------
        $claims    = [];
        $tokenUsed = false;

        if ($tokenFlow) {
            $refused = $this->refuseTokenRequest($request);
            if ($refused !== null) {
                return $refused;
            }

            $result = $this->hmacIssuer->verify((string) $token);

            if ($result->kind === HmacVerifyResult::INVALID) {
                return ErrorFactory::tokenInvalid();
            }
            if ($result->kind === HmacVerifyResult::EXPIRED) {
                return ErrorFactory::tokenExpired();
            }

            // SF3: verify action claim via hash_equals.
            // A valid token must carry action='payment'; any other action (or missing claim) is
            // rejected with the generic tokenInvalid error so we don't leak which claim mismatched.
            $actionClaim = (string) ($result->claims['action'] ?? '');
            if (!hash_equals($actionClaim, 'payment')) {
                return ErrorFactory::tokenInvalid();
            }

            $claims    = $result->claims;
            $tokenUsed = $result->kind === HmacVerifyResult::USED;
        }

        // ------------------------------------------------------------------
        // 2. Idempotency claim — BEFORE the token is consumed and before any payment
        //     row or gateway call. A network retry must not buy a second gateway intent.
        //
        //     The key is natural, not client-invented: the single-use HMAC payment token
        //     already identifies "this one payment attempt for this booking", and the public
        //     form re-sends it verbatim on a retry — so anonymous callers need no
        //     Idempotency-Key header (same server-side-natural-key spirit as
        //     WebhookController deduping on the gateway event id). The admin flow (no
        //     token) opts in with an Idempotency-Key header — see idempotencyKey().
        //
        //     A retry arrives with a token that is already consumed (USED). Claiming
        //     before answering token_used lets that retry replay the original response
        //     instead of sending the client off for a fresh token and a second intent.
        // ------------------------------------------------------------------
        $idemKey  = $this->idempotencyKey($request, $tokenFlow ? (string) $token : null);
        $idemHash = null;

        if ($idemKey !== null) {
            $idemHash = $this->requestHash($request);
            $claim    = $this->idempotencyStore->claim($idemKey, $idemHash, self::IDEMPOTENCY_TTL);

            if ($claim->kind === IdempotencyClaim::CONFLICT) {
                return ErrorFactory::idempotencyConflict();
            }
            if ($claim->kind === IdempotencyClaim::IN_PROGRESS) {
                return ErrorFactory::idempotencyInProgress();
            }
            if ($claim->kind === IdempotencyClaim::HIT) {
                $replay = new WP_REST_Response(
                    json_decode((string) $claim->cachedBody, true) ?? [],
                    (int) $claim->cachedStatus,
                );
                $replay->header('Idempotency-Replayed', 'true');
                return $replay;
            }
            // ACQUIRED — we own the claim; below it is either released or the outcome recorded.
        }

        // ------------------------------------------------------------------
        // 3. Consume the token atomically, BEFORE any side effect.
        //     consumeAtomic() uses INSERT IGNORE: if two concurrent requests both pass
        //     verify() above, only one INSERT wins (rows_affected > 0) → returns true.
        //     The loser gets false → 409. Token stays consumed even if gateway fails later
        //     (security: prevents replay attacks on partial failures).
        // ------------------------------------------------------------------
        $gatewayReached = false;
        try {
            if ($tokenFlow && ($tokenUsed || !$this->hmacIssuer->consumeAtomic((string) $token))) {
                $this->releaseClaim($idemKey, $idemHash);
                return ErrorFactory::tokenUsed();
            }

            // --------------------------------------------------------------
            // 4–8. Resolve, persist, call the gateway. Whether the gateway was reached
            //       decides what happens to the claim: before it, nothing exists remotely
            //       and a retry may run again; from it on, an intent may exist, so the
            //       outcome is recorded and a retry under the same key gets the same answer.
            // --------------------------------------------------------------
            $response = $this->createAuthorizedIntent($request, $claims, $tokenFlow, $gatewayReached);
        } catch (\Throwable $e) {
            if (!$gatewayReached) {
                $this->releaseClaim($idemKey, $idemHash);
                throw $e;
            }

            // An intent may exist gateway-side: answer exactly what a retry will replay.
            self::note($request, 'failed after the gateway call', $e);
            $response = ErrorFactory::custom(
                'minpin_intent_failed',
                __('The payment could not be started. Please try again.', 'minpin'),
                500,
                ['outcome_unknown' => true],
            );
        }

        if ($response instanceof WP_Error && !$gatewayReached) {
            $this->releaseClaim($idemKey, $idemHash);
        } else {
            $this->rememberOutcome($idemKey, $idemHash, $response);
        }

        return $response;
    }

    /**
     * Steps 4–8 for an already authenticated caller. Sets $gatewayReached the moment
     * the gateway is about to be called.
     *
     * @param array<string, mixed> $claims
     */
    private function createAuthorizedIntent(
        WP_REST_Request $request,
        array $claims,
        bool $tokenFlow,
        bool &$gatewayReached,
    ): WP_REST_Response|WP_Error {
        // ------------------------------------------------------------------
        // 4. Resolve gateway. A customer may use only a public one.
        // ------------------------------------------------------------------
        $gatewayId = (string) ($request->get_param('gateway') ?? ($claims['gateway_hint'] ?? ''));
        if ($gatewayId === '') {
            return ErrorFactory::custom('rest_missing_callback_param', 'gateway is required.', 400);
        }

        $gateway = $tokenFlow ? $this->publicGateways->find($gatewayId) : $this->gatewayRegistry->get($gatewayId);
        if ($gateway === null) {
            return ErrorFactory::custom('minpin_gateway_not_registered', 'Unknown gateway.', 404);
        }

        $code = $request->get_param('payment_code');
        if ($code !== null && !$gateway instanceof AcceptsPaymentCode) {
            return ErrorFactory::custom('minpin_payment_code_not_accepted', 'This gateway does not take payment_code.', 400);
        }
        $page = (string) $request->get_param('return_page');
        if ($gateway instanceof PaysOnAnotherPage && PaymentReturnUrl::build($page, 0) === null) {
            return ErrorFactory::custom('rest_invalid_param', 'return_page must be a page of this site.', 400, ['params' => ['return_page']]);
        }

        // ------------------------------------------------------------------
        // 5. Resolve booking
        // ------------------------------------------------------------------
        if ($tokenFlow) {
            $booking = $this->bookingRepo->findByUid((string) ($claims['booking_uid'] ?? ''));
        } else {
            // Admin flow: resolve by id
            $bookingId = $request->get_param('booking_id');
            if (empty($bookingId)) {
                return ErrorFactory::custom('rest_missing_callback_param', 'booking_id is required.', 400);
            }
            $booking = $this->bookingRepo->findById((int) $bookingId);
        }

        if ($booking === null) {
            return ErrorFactory::bookingNotFound();
        }
        if (!PublicGatewayPolicy::accepts($gateway, $booking->getCurrency())) {
            return ErrorFactory::custom('minpin_currency_not_accepted', __('This payment method does not take the currency of the booking. Choose another one.', 'minpin'), 409);
        }

        // ------------------------------------------------------------------
        // 6. Create the pending payment under the booking lock:
        //    booking → its payments → payability → amount → fresh attempt → INSERT → COMMIT.
        // ------------------------------------------------------------------
        $payment = $this->tx->runUnlessError(
            fn (): Payment|WP_Error => $this->createPaymentUnderLock($request, (int) $booking->getId(), $gateway, $claims, $tokenFlow),
        );
        if ($payment instanceof WP_Error) {
            return $payment;
        }

        // ------------------------------------------------------------------
        // 7. Call gateway createIntent — after COMMIT, never under a row lock
        // ------------------------------------------------------------------
        $gatewayReached = true;
        try {
            $intentResult = $gateway->createIntent(
                $payment,
                $this->about($booking, $payment)
                    + ($code !== null ? [AcceptsPaymentCode::OPTION => $code] : [])
                    + ($gateway instanceof PaysOnAnotherPage ? [PaysOnAnotherPage::OPTION => PaymentReturnUrl::build($page, (int) $payment->getId())] : []),
            );
        } catch (GatewayRejectedException $e) {
            // The gateway answered: no attempt exists. The customer may start another one at once.
            self::note($request, 'gateway rejected the payment', $e);
            $this->markRejected($payment, withCode: $code !== null);
            $this->countDecline($tokenFlow && $code !== null);

            return $this->intentFailed($gatewayId, outcomeUnknown: false, message: $e->forCustomer);
        } catch (\Throwable $e) {
            // Outcome unknown: the payment stays open, a late capture still finds it (F25).
            self::note($request, 'gateway createIntent failed', $e);
            return $this->intentFailed($gatewayId, outcomeUnknown: true);
        }

        // Update payment row with gateway intent id (single additional write — idempotent).
        // The intent exists gateway-side now (an offline method has none), so a failed write must not turn into an error
        // the client would retry: log it and still hand the intent back.
        if ($intentResult->gatewayIntentId !== '') {
            $payment->setGatewayPaymentId($intentResult->gatewayIntentId);
        }
        $payment->addGatewayNotes($intentResult->notes);
        if ($payment->hasChanges()) {
            try {
                $this->paymentRepo->save($payment);
            } catch (\Throwable $e) {
                Log::error(sprintf(
                    'MinPin PaymentIntentController: could not store gateway intent %s on payment %d: %s',
                    $intentResult->gatewayIntentId,
                    (int) $payment->getId(),
                    $e->getMessage(),
                ));
            }
        }

        if ($intentResult->event !== null) {
            $this->recordAnswer($request, $payment, $intentResult);
            $this->countDecline($tokenFlow && $intentResult->event->getKind() === 'payment_failed');
        }

        // ------------------------------------------------------------------
        // 8. Return (token was already atomically consumed in step 3)
        // ------------------------------------------------------------------
        return new WP_REST_Response([
            'payment_id'       => $payment->getId(),
            'gateway_intent_id'=> $intentResult->gatewayIntentId,
            'gateway_payload'  => $intentResult->clientData,
        ], 200);
    }

    /** @return array<string, mixed> what a gateway may need to know about the booking: PaymentGatewayInterface::createIntent() */
    private function about(Booking $booking, Payment $payment): array
    {
        $ends = array_map(static fn ($visit): int => $visit->getEnd()->getUtc()->getTimestamp(), $booking->getReservations());

        return ['booking_uid' => $booking->getUid()]
            + ($ends !== [] ? ['last_visit_end' => max($ends)] : [])
            + ($this->items !== null ? ['items' => $this->items->of($booking, $payment->getAmount())] : []);
    }

    /**
     * The service has told at once what happened to the money. It is believed like a webhook: after
     * comparing the sum, currency, booking and mode with our payment (PaymentService::recordEvent()).
     */
    private function recordAnswer(WP_REST_Request $request, Payment $payment, IntentResult $result): void
    {
        try {
            if ($result->event->getDetails() === null) {
                throw new \LogicException('The answer of the gateway has no details to compare.');
            }
            $result->event->setPaymentId((int) $payment->getId());
            $this->paymentService->recordEvent($result->event);
        } catch (\Throwable $e) {
            self::note($request, 'could not record the answer of the gateway', $e); // the webhook will
        }
    }

    /** Before anything is written. The answer never repeats the code. */
    private function refusePaymentCode(WP_REST_Request $request, bool $tokenFlow): ?WP_Error
    {
        $code   = $request->get_param('payment_code');
        $reason = match (true) {
            $code === null                                             => null,
            // Addresses end up in the logs of the web server.
            array_key_exists('payment_code', $request->get_query_params()) => 'payment_code belongs in the body of the request.',
            !$tokenFlow                                                => 'payment_code needs a payment token.',
            !is_string($code) || preg_match(self::PAYMENT_CODE, $code) !== 1 => 'payment_code must be a string of 1 to 1024 printable characters.',
            default                                                    => null,
        };

        return $reason !== null ? ErrorFactory::custom('rest_invalid_param', $reason, 400, ['params' => ['payment_code']]) : null;
    }

    /** The text of an exception may quote what the gateway was sent, so with a code only its place is logged. */
    private static function note(WP_REST_Request $request, string $what, \Throwable $e): void
    {
        Log::error(sprintf('MinPin PaymentIntentController: %s: %s', $what, $request->get_param('payment_code') === null
            ? $e->getMessage()
            : sprintf('%s at %s:%d', $e::class, basename($e->getFile()), $e->getLine())));
    }

    /** Checks of a token request that need neither the token nor the database. */
    private function refuseTokenRequest(WP_REST_Request $request): ?WP_Error
    {
        $ip       = ClientIpResolver::network($this->ipResolver->resolve($_SERVER, $this->trustedProxies->cidrs()));
        $decision = $this->rateLimiter->check('payment-intent:ip:' . hash('sha256', $ip), self::IP_LIMIT, self::IP_WINDOW);
        if (!$decision->allowed) {
            return ErrorFactory::rateLimited('payment-intent:ip', $decision->retryAfter);
        }
        $day = $this->dayBuckets();
        if ($day !== null) {
            $declines = $this->rateLimiter->peek($day['declines'], self::DAY_DECLINES);
            $attempts = $declines->allowed ? $this->rateLimiter->check($day['attempts'], self::DAY_ATTEMPTS, self::DAY) : $declines;
            if (!$attempts->allowed) {
                return $this->tooManyFailures($attempts->retryAfter);
            }
        }

        $sent = array_values(array_filter(
            self::TOKEN_ONLY_CLAIMS,
            static fn (string $name): bool => $request->get_param($name) !== null,
        ));
        if ($sent !== []) {
            return ErrorFactory::custom(
                'rest_invalid_param',
                sprintf('Not allowed with a payment token: %s.', implode(', ', $sent)),
                400,
                ['params' => $sent],
            );
        }

        return null;
    }

    /** @return array{attempts: string, declines: string}|null null when everybody comes from this address */
    private function dayBuckets(): ?array
    {
        $ip = $this->ipResolver->resolve($_SERVER, $this->trustedProxies->cidrs());
        if (ClientIpResolver::isShared($ip)) {
            return null;
        }
        $network = hash('sha256', ClientIpResolver::network($ip));

        return ['attempts' => 'payment-intent:day:' . $network, 'declines' => 'payment-declined:day:' . $network];
    }

    private function countDecline(bool $isDecline): void
    {
        $day = $isDecline ? $this->dayBuckets() : null;
        if ($day !== null) {
            $this->rateLimiter->check($day['declines'], self::DAY_DECLINES, self::DAY);
        }
    }

    private function tooManyFailures(int $retryAfter): WP_Error
    {
        return ErrorFactory::custom(
            'minpin_too_many_payment_attempts',
            __('There were too many payment attempts. Please try again later or contact us.', 'minpin'),
            429,
            ['retry_after' => $retryAfter],
        );
    }

    /** @param array<int, Payment> $payments */
    private function pauseAfterFailures(array $payments): int
    {
        $ages = [];
        foreach ($payments as $payment) {
            // One attempt may have had several cards.
            $declines = max($payment->declines(), $payment->getStatus() === PaymentStatus::Failed ? 1 : 0);
            $age      = $declines > 0 ? BookingPayability::ageSeconds($payment) : null;
            if ($age !== null && $age < self::DECLINES_WINDOW) {
                array_push($ages, ...array_fill(0, min($declines, self::BOOKING_DECLINES), $age));
            }
        }
        sort($ages);

        return count($ages) < self::BOOKING_DECLINES ? 0 : self::DECLINES_WINDOW - $ages[self::BOOKING_DECLINES - 1];
    }

    /** @param array<string, mixed> $claims */
    private function createPaymentUnderLock(
        WP_REST_Request $request,
        int $bookingId,
        PaymentGatewayDescriptor $gateway,
        array $claims,
        bool $tokenFlow,
    ): Payment|WP_Error {
        $booking = $this->bookingRepo->lockById($bookingId);
        if ($booking === null) {
            return ErrorFactory::bookingNotFound();
        }
        $payments = $this->paymentRepo->lockByBooking('appointment', $bookingId);

        $pause    = $tokenFlow ? $this->pauseAfterFailures($payments) : 0;
        if ($pause > 0) {
            return $this->tooManyFailures($pause);
        }

        $withCode = $request->get_param('payment_code') !== null;
        // A new code is never sent for an old payment.
        $due  = $tokenFlow && !$withCode ? $this->payability->payableAmount($booking, self::paysInFull($claims)) : null;
        $open = $due !== null ? $this->openAttempt($payments, $gateway, $due) : null;

        $amount = $tokenFlow
            ? $this->authorizedAmount($booking, $claims, $this->blocking($payments, $gateway, $withCode, $open))
            : $this->adminAmount($request, $booking);
        if ($amount instanceof WP_Error) {
            return $amount;
        }
        if ($tokenFlow && $gateway instanceof OfflineGateway) {
            $this->waitForStaff($booking, $payments, $open, $gateway);
        }
        if ($open !== null) {
            return $open;
        }

        $payment = new Payment();
        $payment->setModuleType('appointment');
        $payment->setModuleBookingId($bookingId);
        $payment->setGateway($gateway->getId());
        if ($gateway instanceof ReportsGatewayMode) {
            // Before the call: the webhook compares it, and may arrive before the answer.
            $payment->setGatewayMode($gateway->getMode());
        }
        $payment->setAmount($amount);
        if ($booking->getCustomerId() !== null) {
            $payment->setCustomerId($booking->getCustomerId());
        }
        if ($withCode) {
            $payment->transitionTo(PaymentStatus::Processing); // the next call may take the money
        }
        $this->paymentRepo->save($payment);

        return $payment;
    }

    /**
     * The attempts that may be taking money right now. Where our server captures, an attempt takes
     * none until we say so; and a customer who captures there, sends a code or leaves for another
     * page has left the form of the other gateway. Whoever left for another page may be paying there.
     *
     * @param array<int, Payment> $payments
     * @param ?Payment            $open the attempt this request continues
     * @return array<int, Payment>
     */
    private function blocking(array $payments, PaymentGatewayDescriptor $chosen, bool $withCode, ?Payment $open): array
    {
        $leftOthers = $withCode || $chosen instanceof CapturesOnServer || $chosen instanceof PaysOnAnotherPage || $chosen instanceof OfflineGateway;

        return array_filter($payments, function (Payment $payment) use ($leftOthers, $open): bool {
            $gateway = $this->gatewayRegistry->get($payment->getGateway());

            return $payment->getId() !== $open?->getId() && !OfflinePayments::isPromise($payment) && (
                $payment->getStatus() !== PaymentStatus::Pending
                || $gateway instanceof PaysOnAnotherPage
                || !($leftOthers || $gateway instanceof CapturesOnServer)
            );
        });
    }

    /** Sent with a code and not settled yet: however old it is, the money may have been taken. */
    private function isUnsettledCode(Payment $payment): bool
    {
        return $payment->getStatus() === PaymentStatus::Processing
            && $this->gatewayRegistry->get($payment->getGateway()) instanceof AcceptsPaymentCode;
    }

    /**
     * The customer closed the window or came back and clicked again: the gateway returns the same order.
     *
     * @param array<int, Payment> $payments
     */
    private function openAttempt(array $payments, PaymentGatewayDescriptor $gateway, Money $amount): ?Payment
    {
        if (!$gateway instanceof CapturesOnServer && !$gateway instanceof PaysOnAnotherPage && !$gateway instanceof OfflineGateway) {
            return null;
        }
        foreach ($payments as $payment) {
            if (
                $payment->getGateway() === $gateway->getId()
                && $payment->getStatus() === PaymentStatus::Pending
                && $payment->getAmount()->equals($amount)
                && (!$gateway instanceof ReportsGatewayMode || $payment->getGatewayMode() === $gateway->getMode())
                && ($gateway instanceof OfflineGateway || (BookingPayability::ageSeconds($payment) ?? PHP_INT_MAX) < self::REUSE_SECONDS)
            ) {
                return $payment;
            }
        }

        return null;
    }

    /**
     * The signed amount, if it is still exactly what the locked booking owes.
     *
     * @param array<string, mixed> $claims
     * @param array<int, Payment>  $payments attempts that may block this one
     */
    private function authorizedAmount(Booking $booking, array $claims, array $payments): Money|WP_Error
    {
        $due   = $this->payability->payableAmount($booking, self::paysInFull($claims));
        $claim = (string) ($claims['amount'] ?? '');
        if (
            $due === null
            || !is_numeric($claim)
            || !$due->equals(Money::from($claim, (string) ($claims['currency'] ?? '')))
        ) {
            return ErrorFactory::custom('minpin_booking_not_payable', __('This booking cannot be paid.', 'minpin'), 409);
        }

        $wait = BookingPayability::freshAttemptSeconds($payments);
        if ($wait === 0 && array_filter($payments, $this->isUnsettledCode(...)) !== []) {
            $wait = BookingPayability::FRESH_ATTEMPT_SECONDS;
        }
        if ($wait > 0) {
            return ErrorFactory::custom(
                'minpin_payment_in_progress',
                __('A payment for this booking is already in progress.', 'minpin'),
                409,
                ['retry_after' => $wait],
            );
        }

        return $due;
    }

    /** @param array<string, mixed> $claims signed when the token was issued */
    private static function paysInFull(array $claims): bool
    {
        return ($claims['in_full'] ?? false) === true;
    }

    /**
     * The customer will pay later, on site or by bank transfer: the booking keeps its time without a
     * deadline and waits for staff, like one made with "Confirm by hand".
     *
     * @param array<int, Payment> $payments
     * @param ?Payment            $open     the promise this request repeats
     */
    private function waitForStaff(Booking $booking, array $payments, ?Payment $open, OfflineGateway $gateway): void
    {
        foreach ($payments as $payment) {
            if ($payment->getId() !== $open?->getId() && OfflinePayments::isPromise($payment)) {
                $payment->transitionTo(PaymentStatus::Cancelled); // changed their mind
                $this->paymentRepo->save($payment);
            }
        }
        if (!$booking->isPending()) {
            return;
        }
        $before = BookingBefore::of($booking);
        $booking->transitionTo(BookingStatus::OnHold); // clears payment_due_gmt
        $this->bookingRepo->save($booking, suppressEvents: true);
        $this->log?->log(
            'booking',
            (int) $booking->getId(),
            'payment_promised',
            new ActivityNote('payment_promised', ['method' => $gateway->getId()]),
            oldValues: ['status' => BookingStatus::Pending->value],
            newValues: ['status' => BookingStatus::OnHold->value],
            moduleType: 'appointment',
        );
        $this->tx->afterCommit(function () use ($booking, $before): void {
            try {
                $this->events?->dispatch('booking.status_changed', (object) [
                    'booking' => $booking,
                    'before'  => $before,
                    'from'    => BookingStatus::Pending->value,
                    'to'      => BookingStatus::OnHold->value,
                ]);
                $this->events?->dispatch('booking.pays_later', (object) ['booking' => $booking]);
            } catch (\Throwable $e) {
                Log::error('MinPin: a listener failed after a customer chose to pay later: ' . $e->getMessage());
            }
        });
    }

    private function adminAmount(WP_REST_Request $request, Booking $booking): Money|WP_Error
    {
        $amount = (string) ($request->get_param('amount') ?? '0.00');
        if (preg_match('/^\d+(\.\d+)?$/', $amount) !== 1) {
            return ErrorFactory::custom('rest_invalid_param', 'amount must be a decimal number.', 400, ['params' => ['amount']]);
        }

        return Money::from($amount, (string) ($request->get_param('currency') ?? $booking->getCurrency()));
    }

    /** Under the same locks as every payment write; a webhook that got there first wins. */
    private function markRejected(Payment $payment, bool $withCode): void
    {
        try {
            $this->tx->run(function () use ($payment, $withCode): void {
                $this->bookingRepo->lockById($payment->getModuleBookingId());
                $stored = $this->paymentRepo->lockByBooking('appointment', $payment->getModuleBookingId())[(int) $payment->getId()] ?? null;
                // Without a code "processing" means that another request is capturing the same order.
                if ($stored?->getStatus() === ($withCode ? PaymentStatus::Processing : PaymentStatus::Pending)) {
                    $stored->transitionTo(PaymentStatus::Failed);
                    $this->paymentRepo->save($stored);
                }
            });
        } catch (\Throwable $e) {
            Log::error('MinPin PaymentIntentController: could not mark the rejected payment failed: ' . $e->getMessage());
        }
    }

    private function intentFailed(string $gatewayId, bool $outcomeUnknown, string $message = ''): WP_Error
    {
        // Recorded under the idempotency key: the same key gets the same 502 instead of
        // possibly buying a second intent.
        return ErrorFactory::custom(
            'minpin_intent_failed',
            $message !== '' ? $message : __('The payment could not be started. Please try again.', 'minpin'),
            502,
            ['gateway' => $gatewayId, 'outcome_unknown' => $outcomeUnknown],
        );
    }

    // -----------------------------------------------------------------------
    // Schema
    // -----------------------------------------------------------------------

    public function get_item_schema(): array
    {
        return [
            'title' => 'payment_intent',
            'type'  => 'object',
            'properties' => [
                'payment_id'        => ['type' => 'integer'],
                'gateway_intent_id' => ['type' => 'string'],
                'gateway_payload'   => ['type' => 'object'],
            ],
        ];
    }

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    /**
     * The idempotency key for this request, or null when nothing identifies it.
     *
     *   - Token flow (public form): the single-use HMAC payment token — a natural key the
     *     form already re-sends verbatim on a retry, so anonymous callers need no header.
     *     An `Idempotency-Key` header is ignored here: a client-chosen key that is not tied
     *     to a secret would let anyone who guesses it read another caller's cached intent.
     *   - Admin flow (no token): an explicit `Idempotency-Key` header, scoped to the current
     *     WP user so two admins cannot collide or read each other's replays. Without the
     *     header the admin flow stays unprotected on purpose: a booking may legitimately
     *     need a second intent (a retried failed payment, a different amount), so there is
     *     no natural one-intent-per-booking key to enforce.
     *
     * The stored key is always a sha256 hex digest — exactly 64 chars, the width of
     * `minpin_idempotency_keys.idempotency_key`. A longer key would be silently truncated
     * by INSERT IGNORE and every retry would then answer 409 in-progress until expiry.
     */
    private function idempotencyKey(WP_REST_Request $request, ?string $token): ?string
    {
        if ($token !== null && $token !== '') {
            return hash('sha256', 'payment-intent:token:' . $token);
        }

        $header = $request->get_header('idempotency-key');
        if (is_string($header) && $header !== '') {
            return hash('sha256', 'payment-intent:admin:' . \get_current_user_id() . ':' . $header);
        }

        return null;
    }

    /**
     * Fingerprint of the inputs that decide the intent. They are read with get_param(),
     * so they may come from the query string or the body — hashing only the body would
     * let a changed query value replay the wrong intent. The token is not part of it:
     * in the token flow it already is the key. payment_code is left out on purpose: it must not be
     * stored in any form, and another code with the same token gets the first answer.
     */
    private function requestHash(WP_REST_Request $request): string
    {
        $inputs = [];
        foreach (['amount', 'booking_id', 'currency', 'gateway', 'return_page'] as $name) {
            $value = $request->get_param($name);
            $inputs[$name] = $value === null ? null : (string) $value;
        }

        return IdempotencyStore::buildFingerprint(
            'POST',
            '/' . $this->namespace . '/' . $this->rest_base . '/intent',
            (string) json_encode($inputs),
        );
    }

    /** Drop an acquired claim: nothing happened that a retry could duplicate. */
    private function releaseClaim(?string $key, ?string $hash): void
    {
        if ($key === null || $hash === null) {
            return;
        }

        try {
            $this->idempotencyStore->release($key, $hash);
        } catch (\Throwable $e) {
            Log::error('MinPin PaymentIntentController: could not release idempotency key: ' . $e->getMessage());
        }
    }

    /**
     * Record the answer under the claim so a retry with the same key replays it.
     * Errors are stored in the shape the REST server would have sent them.
     */
    private function rememberOutcome(?string $key, ?string $hash, WP_REST_Response|WP_Error $outcome): void
    {
        if ($key === null || $hash === null) {
            return;
        }

        if ($outcome instanceof WP_Error) {
            $data   = $outcome->get_error_data();
            $status = is_array($data) && isset($data['status']) ? (int) $data['status'] : 500;
            $body   = [
                'code'    => $outcome->get_error_code(),
                'message' => $outcome->get_error_message(),
                'data'    => $data,
            ];
        } else {
            $status = $outcome->get_status();
            $body   = $outcome->get_data();
        }

        try {
            $stored = $this->idempotencyStore->finalize(
                $key,
                $hash,
                $status,
                (string) json_encode($body),
                self::IDEMPOTENCY_TTL,
            );
        } catch (\Throwable $e) {
            $stored = false;
            Log::error('MinPin PaymentIntentController: could not store idempotent response: ' . $e->getMessage());
        }

        if (!$stored) {
            // The placeholder stays: a retry answers 409 in-progress until the key expires,
            // which is safer than letting it buy a second intent.
            Log::error('MinPin PaymentIntentController: idempotent response was not stored; retries will see 409 until the key expires.');
        }
    }

    /** @return array<string, mixed> */
    private function intent_args(): array
    {
        return [
            'token'      => ['type' => 'string',  'description' => 'HMAC payment token from /bookings/public/{uid}/payment-token'],
            'gateway'    => ['type' => 'string',  'description' => 'Gateway id (e.g. stripe, paypal).'],
            'payment_code' => ['type' => 'string', 'description' => 'One-time code of the card (token flow only, body only, gateways that accept it).'],
            'return_page'  => ['type' => 'string', 'description' => 'Page of the booking form, for gateways that pay on another page.'],
            'booking_id' => ['type' => 'integer', 'description' => 'Booking id (admin flow only; token flow reads from claims).'],
            'amount'     => ['type' => 'string',  'description' => 'Amount (admin flow only; refused with a token).'],
            'currency'   => ['type' => 'string',  'description' => 'Currency (admin flow only; the booking currency by default).'],
        ];
    }
}
