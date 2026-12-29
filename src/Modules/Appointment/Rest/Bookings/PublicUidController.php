<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Bookings;

use MinPin\Core\Enums\PaymentStatus;
use MinPin\Core\Payments\OfflinePayments;
use MinPin\Core\Payments\PaymentRepository;
use MinPin\Core\Security\ClientIpResolver;
use MinPin\Core\Security\HmacTokenIssuer;
use MinPin\Core\Security\RateLimiter;
use MinPin\Core\Security\TrustedProxies;
use MinPin\Modules\Appointment\Entities\Booking;
use MinPin\Modules\Appointment\Payments\BookingPayability;
use MinPin\Modules\Appointment\Repositories\BookingRepository;
use MinPin\WordPress\Rest\ErrorFactory;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Public uid routes — no authentication required; enumeration-hardened.
 *
 * Routes (namespace minpin/v1):
 *   GET  /bookings/public/{uid}              — minimal booking shape (no PII)
 *   POST /bookings/public/{uid}/payment-token — rate-limited token issuance
 *
 * Security:
 *   §4.2 Enumeration hardening:
 *     - Generic 404 (minpin_booking_not_found) for "not found" AND "not accessible".
 *     - hash_equals() constant-time uid comparison.
 *   §4.2 Rate limits:
 *     - Payment-token: IP bucket 10/min (payment-token:ip:{sha256(ip)})
 *                      uid bucket 5/min (payment-token:uid:{sha256(uid)})
 *
 * PII policy:
 *   Public responses MUST NOT include customer email, phone, name, or internal_notes.
 *   These are gated at the serialization layer — only id, uid, status, reservations
 *   (start, end, service_id), and totals are returned.
 *
 */
class PublicUidController extends WP_REST_Controller
{
    /**
     * Uid route pattern: exactly 32 lowercase hex chars (spec D7, F11; B-2 §3.8:
     * bin2hex(random_bytes(16))). Hyphenated or 36-char uids are not routable.
     */
    private const UID_PATTERN = '(?P<uid>[a-f0-9]{32})';

    /** TTL for issued payment tokens (seconds). §4.1: 900 s = 15 min. */
    private const PAYMENT_TOKEN_TTL = 900;

    /** Payment-token: max 10 requests per minute per IP. */
    private const TOKEN_IP_LIMIT  = 10;
    private const TOKEN_IP_WINDOW = 60;

    /** Payment-token: max 5 requests per minute per booking uid. */
    private const TOKEN_UID_LIMIT  = 5;
    private const TOKEN_UID_WINDOW = 60;

    /** The only source of trusted proxy CIDRs. */
    private readonly TrustedProxies $trustedProxies;

    /**
     * @param ?TrustedProxies    $trustedProxies Plugin::trustedProxies(); null reads the same option.
     */
    public function __construct(
        private readonly BookingRepository $repo,
        private readonly HmacTokenIssuer $hmac,
        private readonly RateLimiter $rateLimiter,
        private readonly ClientIpResolver $ipResolver,
        ?TrustedProxies $trustedProxies = null,
        private readonly ?BookingPayability $payability = null,
        private readonly ?PaymentRepository $payments = null,
    ) {
        $this->trustedProxies = $trustedProxies ?? new TrustedProxies();
        $this->namespace = 'minpin/v1';
        $this->rest_base = 'bookings/public';
    }

    public function register_routes(): void
    {
        // GET /bookings/public/{uid}
        register_rest_route($this->namespace, '/' . $this->rest_base . '/' . self::UID_PATTERN, [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'get_item'],
                'permission_callback' => '__return_true',
                'args' => [
                    'uid' => [
                        'type'              => 'string',
                        'required'          => true,
                        'sanitize_callback' => 'sanitize_text_field',
                    ],
                ],
            ],
        ]);

        // POST /bookings/public/{uid}/payment-token
        register_rest_route($this->namespace, '/' . $this->rest_base . '/' . self::UID_PATTERN . '/payment-token', [
            [
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'issue_payment_token'],
                'permission_callback' => '__return_true',
                'args' => [
                    'uid' => [
                        'type'              => 'string',
                        'required'          => true,
                        'sanitize_callback' => 'sanitize_text_field',
                    ],
                    'gateway_hint' => [
                        'type'              => 'string',
                        'required'          => false,
                        'sanitize_callback' => 'sanitize_text_field',
                    ],
                    // The whole price at once instead of the deposit.
                    'in_full' => ['type' => 'boolean', 'default' => false],
                ],
            ],
        ]);
    }

    // -----------------------------------------------------------------------
    // GET /bookings/public/{uid}
    // -----------------------------------------------------------------------

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function get_item($request)
    {
        $uid     = (string) $request->get_param('uid');
        $booking = $this->lookupBooking($uid);
        if ($booking instanceof WP_Error) {
            return $booking;
        }

        return new WP_REST_Response($this->toPublicShape($booking), 200);
    }

    // -----------------------------------------------------------------------
    // POST /bookings/public/{uid}/payment-token
    // -----------------------------------------------------------------------

    /**
     * Issue a short-lived HMAC payment token for the public booking flow.
     *
     * Token claims (§4.1):
     *   booking_uid, action, amount, currency, gateway_hint, in_full, issued_at, expires_at
     *
     * @return WP_REST_Response|WP_Error
     */
    public function issue_payment_token($request)
    {
        $uid = (string) $request->get_param('uid');
        $ip  = $this->resolveIp();

        // B4: Rate-limit gate — both IP bucket and uid bucket
        $ipBucket  = 'payment-token:ip:' . hash('sha256', $ip);
        $uidBucket = 'payment-token:uid:' . hash('sha256', $uid);

        $ipDecision = $this->rateLimiter->check($ipBucket, self::TOKEN_IP_LIMIT, self::TOKEN_IP_WINDOW);
        if (!$ipDecision->allowed) {
            return $this->rateLimitedResponse($ipBucket, $ipDecision->retryAfter);
        }

        $uidDecision = $this->rateLimiter->check($uidBucket, self::TOKEN_UID_LIMIT, self::TOKEN_UID_WINDOW);
        if (!$uidDecision->allowed) {
            return $this->rateLimitedResponse($uidBucket, $uidDecision->retryAfter);
        }

        // Booking lookup — generic 404 (§4.2)
        $booking = $this->lookupBooking($uid);
        if ($booking instanceof WP_Error) {
            return $booking;
        }

        $gatewayHint = (string) ($request->get_param('gateway_hint') ?? '');

        // The sum left to pay, not the total: the intent accepts the token only while the
        // locked booking still owes exactly this.
        // Whoever pays on site pays everything there; a deposit is for paying now.
        $inFull = $request->get_param('in_full') === true || $gatewayHint === OfflinePayments::ON_SITE;
        $due    = $this->payability?->payableAmount($booking, $inFull);
        if ($due === null) {
            return ErrorFactory::custom('minpin_booking_not_payable', __('This booking cannot be paid.', 'minpin'), 409);
        }

        $token = $this->hmac->issue([
            'booking_uid'  => $booking->getUid(),
            'action'       => 'payment',
            'amount'       => $due->getAmount(),
            'currency'     => $due->getCurrency(),
            'gateway_hint' => $gatewayHint,
            'in_full'      => $inFull,
        ], self::PAYMENT_TOKEN_TTL);

        // N1: Read expires_at from the token's own claim (not time()+TTL) for test-clock stability
        $expiresAt = $this->hmac->decodeIssuedExpiry($token);

        return new WP_REST_Response([
            'token'      => $token,
            'amount'     => $due->getAmount(),
            'currency'   => $due->getCurrency(),
            'expires_at' => $expiresAt,
        ], 200);
    }

    // -----------------------------------------------------------------------
    // Private helpers
    // -----------------------------------------------------------------------

    /**
     * Constant-time uid lookup using hash_equals() (§4.2 enumeration hardening).
     *
     * Returns the Booking entity or a generic 404 WP_Error. The same 404 code
     * is returned for "not found" and "uid mismatch" — no differentiation that
     * would leak existence.
     *
     * @return Booking|WP_Error
     */
    private function lookupBooking(string $uid): Booking|WP_Error
    {
        $booking = $this->repo->findByUid($uid);
        if ($booking === null) {
            return ErrorFactory::bookingNotFound();
        }

        // Constant-time comparison prevents timing-based enumeration (§4.2)
        if (!hash_equals($booking->getUid(), $uid)) {
            return ErrorFactory::bookingNotFound();
        }

        return $booking;
    }

    /**
     * Build the minimal public response shape.
     *
     * PII EXCLUDED: customer_name, customer_email, customer_phone, internal_notes.
     * Included: id, uid, status, reservations (start, end, service_id), totals.
     *
     * @return array<string, mixed>
     */
    private function toPublicShape(Booking $booking): array
    {
        $reservations = array_map(
            static fn ($r) => [
                'id'         => $r->getId(),
                'start'      => $r->getStart()->getUtc()->format('Y-m-d\TH:i:s\Z'),
                'end'        => $r->getEnd()->getUtc()->format('Y-m-d\TH:i:s\Z'),
                'service_id' => $r->getServiceId(),
            ],
            $booking->getReservations(),
        );
        $due     = $this->payability?->amountDue($booking) ?? $booking->getTotal();
        $dueDate = $booking->getPaymentDueGmt();

        return [
            'id'           => $booking->getId(),
            'uid'          => $booking->getUid(),
            'status'       => $booking->getStatus()->value,
            'reservations' => array_values($reservations),
            'totals'       => [
                'subtotal' => $booking->getSubtotal()->getAmount(),
                'discount' => $booking->getDiscount()->getAmount(),
                'tax'      => $booking->getTax()->getAmount(),
                'total'    => $booking->getTotal()->getAmount(),
            ],
            'currency'     => $booking->getCurrency(),
            // The form polls this after paying: only the server's word confirms the booking.
            'payment'      => [
                'required'   => $booking->isPending() && $dueDate !== null && $due->isPositive(),
                'amount_due' => $due->getAmount(),
                'due_gmt'    => $dueDate !== null ? str_replace(' ', 'T', $dueDate) . 'Z' : null,
                // The last attempt did not go through: the customer may pay again.
                'failed'     => $this->lastAttemptFailed($booking),
            ],
        ];
    }

    private function lastAttemptFailed(Booking $booking): bool
    {
        $last = null;
        foreach ($this->payments?->findByModuleBooking('appointment', (int) $booking->getId()) ?? [] as $payment) {
            $last = $last === null || $payment->getId() > $last->getId() ? $payment : $last;
        }

        return in_array($last?->getStatus(), [PaymentStatus::Failed, PaymentStatus::Cancelled], true);
    }

    /**
     * Resolve client IP via ClientIpResolver with the trusted proxy list.
     */
    private function resolveIp(): string
    {
        return ClientIpResolver::network($this->ipResolver->resolve($_SERVER, $this->trustedProxies->cidrs()));
    }

    /**
     * SF2: Return a WP_REST_Response for 429 with the mandatory Retry-After header.
     * The spec §4.2 requires Retry-After on all public rate-limited responses.
     */
    private function rateLimitedResponse(string $bucket, int $retryAfter): WP_REST_Response
    {
        $error = ErrorFactory::rateLimited($bucket, $retryAfter);
        $response = new WP_REST_Response(
            [
                'code'    => $error->get_error_code(),
                'message' => $error->get_error_message(),
                'data'    => $error->get_error_data(),
            ],
            429,
        );
        $response->header('Retry-After', (string) $retryAfter);
        return $response;
    }
}
