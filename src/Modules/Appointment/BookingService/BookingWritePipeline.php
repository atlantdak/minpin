<?php

declare(strict_types=1);

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Messages for the log and for JSON answers, not HTML.

namespace MinPin\Modules\Appointment\BookingService;

use MinPin\Core\ActivityLog\ActivityLogger;
use MinPin\Core\ActivityLog\ActivityNote;
use MinPin\Core\ActivityLog\AuditDiff;
use MinPin\Core\ActivityLog\AuditFields;
use MinPin\Core\Contracts\EventDispatcherInterface;
use MinPin\Core\Customers\Customer;
use MinPin\Core\Customers\CustomerRepository;
use MinPin\Core\Database\AfterCommitException;
use MinPin\Core\Database\TransactionRunner;
use MinPin\Core\Identity\CustomerMatchService;
use MinPin\Core\Identity\MatchResult;
use MinPin\Core\Log;
use MinPin\Core\Payments\PaymentAggregationService;
use MinPin\Core\Security\ClientIpResolver;
use MinPin\Core\Security\IdempotencyClaim;
use MinPin\Core\Security\IdempotencyStore;
use MinPin\Core\Security\RateLimiter;
use MinPin\Core\Security\TrustedProxies;
use MinPin\Modules\Appointment\AvailabilityCalculator;
use MinPin\Modules\Appointment\BookingService\DstValidatorInterface;
use MinPin\Modules\Appointment\BookingTerms;
use MinPin\Modules\Appointment\Repositories\CouponRepository;
use MinPin\Modules\Appointment\Entities\Booking;
use MinPin\Modules\Appointment\Entities\Cancellation;
use MinPin\Modules\Appointment\Entities\Reservation;
use MinPin\Modules\Appointment\Entities\Service;
use MinPin\Modules\Appointment\Enums\BookingOrigin;
use MinPin\Modules\Appointment\Enums\BookingStatus;
use MinPin\Modules\Appointment\Enums\CancelledBy;
use MinPin\Modules\Appointment\Enums\CancelReason;
use MinPin\Modules\Appointment\Enums\ScheduleType;
use MinPin\Modules\Appointment\FormFields\FormAnswers;
use MinPin\Modules\Appointment\FormFields\FormFields;
use MinPin\Modules\Appointment\PriceCalculator;
use MinPin\Modules\Appointment\Repositories\BookingRepository;
use MinPin\Modules\Appointment\Repositories\ReservationRepository;
use MinPin\Modules\Appointment\Repositories\ServiceRepository;
use MinPin\Modules\Appointment\Rest\Bookings\PublicBookingShape;
use MinPin\Modules\Appointment\Scope\BookingScope;
use MinPin\Modules\Appointment\Scope\BookingScopeSource;
use MinPin\Modules\Appointment\SettingsAdapter;
use MinPin\WordPress\Rest\ErrorFactory;
use Closure;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Orchestrates the full booking write-path.
 * Step numbers match the "Step N" comments in the code; they are listed in execution order.
 *
 * Before the transaction (createOrUpdate()):
 *  1.  rateLimitGate        — per {method}:{route}:{ip} bucket; a signed-in employee has their own
 *  1b. forbiddenKeysGate    — keys the actor may not send
 *  3.  permissionCheck      — minpin_manage_bookings (admin actor only); before the claim, so a
 *                             replay is authorized like a fresh write
 *  2.  idempotencyCheck     — claim the key, or replay / 409 in progress / 422 conflict; a staff
 *                             replay is served only while the viewer may still see the booking
 *  4.  validatePayload      — service_id on create, status value, reservations an array
 *  4a. requireConsent       — a visitor accepts the terms page; after the claim, so a replay
 *                             gets its booking even if the page was chosen since
 *  4b. acceptFormAnswers    — answers to the questions of add-ons; after the claim, so a replay
 *                             does not depend on what the add-ons declare now
 *  5.  runTransaction       — pre-read, EmployeeLockPlanner, named employee locks, then
 *                             TransactionRunner::runUnlessError(); a stale lock plan retries
 *                             up to LOCK_PLAN_ATTEMPTS times
 * Inside the transaction (writeInTransaction()):
 *  7.  loadOrNewBooking     — fresh read of the booking, or a new one with a 32-hex uid;
 *  7b.                        the lock plan must cover the booking as it is now
 *  7c. staff scope          — an existing booking outside the viewer's scope is 404 (capability spec D5)
 *  6.  matchOrCreateCustomer
 *  8.  resolveCoupon        — kept / sent coupon + BookingCouponLocker guard
 *  9a. scopeGate            — every reservation the write touches must be in scope (D3/D5)
 *  9.  validateReservationDiff — ReservationDiffer, reservation fields, slot check through
 *                             SlotMatcher in the actor's mode; an admin write into a
 *                             break needs confirm_break_overlap + minpin_book_during_breaks (§17.3)
 * 10.  recomputePrice       — only for a create or an update that sends a price key
 * 11.  validateFsmTransition
 * 12.  executeOrderedWrites — reservations deleted/updated → booking → reservations created → log
 * 13.  holdCouponUsage      — counted id read FOR UPDATE, then the coupon row lock (D14)
 * 13b. logBreakOverrides    — schedule_break_override for each reservation booked over a break
 * 13c. snapshotInTransaction — the booking re-read with its final reservations, under the locks;
 *                             the response, the idempotency cache and the events use it
 * 13c'. FormAnswers::save  — the add-ons save the answers; a failure rolls the booking back
 * 13d. stillClaimed         — the idempotency claim is still this request's; a lost one rolls back
 * 14.  COMMIT               — by the runner when the callback returns
 * After COMMIT and after the locks are released (finishAfterCommit()):
 * 15/17. idempotency finalize + response — a failure never turns the committed write into an error
 * 16.  events               — reservation.deleted, booking.* (failures logged)
 *
 * Every path that does not commit releases the idempotency claim.
 *
 */
final class BookingWritePipeline implements BookingWritePipelineInterface
{
    /** Rate limit: max writes of a visitor per IP per window. */
    private const RATE_LIMIT_MAX    = 20;
    /** The same for a signed-in employee: a busy front desk writes many bookings from one address. */
    private const STAFF_RATE_LIMIT_MAX = 1000;
    private const RATE_LIMIT_WINDOW = 3600; // 1 hour

    /** Idempotency key TTL (24 h per common practice). */
    private const IDEMPOTENCY_TTL = 86400;

    /** Lets an admin write book over an employee's break after confirming. */
    private const BOOK_DURING_BREAKS_CAP = 'minpin_book_during_breaks';

    /**
     * Lock + transaction attempts when the booking changes under a stale lock plan.
     * After the last one the write answers 409 minpin_slot_busy, like a lock timeout.
     */
    public const LOCK_PLAN_ATTEMPTS = 3;

    private readonly TransactionRunner $tx;
    private readonly EmployeeBookingLock $employeeLocks;
    private readonly EmployeeLockPlanner $lockPlanner;
    private readonly SlotMatcher $slots;
    private readonly ReservationTimes $reservationTimes;
    private readonly PublicBookingStatusPolicy $publicStatusPolicy;
    /** @var Closure():int */
    private readonly Closure $currentUserId;

    /**
     * The viewer's scope as re-read under lock by the current write attempt.
     * Set at the start of writeInTransaction(); null outside a write.
     */
    private ?BookingScope $lockedScope = null;

    /** This request's hold of its idempotency key; null when no key was sent. */
    private ?int $claimLease = null;

    /** Checked answers to the questions of add-ons; null for an update. */
    private ?FormAnswers $formAnswers = null;

    /** A visitor was asked to accept the terms page and did. */
    private bool $consentGiven = false;

    private BookingOrigin $origin = BookingOrigin::Staff;

    public function __construct(
        private readonly BookingRepository $bookings,
        private readonly ReservationRepository $reservations,
        private readonly CustomerMatchService $customerMatch,
        private readonly CouponRepository $coupons,
        private readonly PriceCalculator $pricing,
        private readonly AvailabilityCalculator $availability,
        private readonly ReservationDiffer $differ,
        private readonly BookingFsmValidator $fsm,
        private readonly BookingCouponLocker $couponLocker,
        private readonly EventDispatcherInterface $events,
        private readonly ActivityLogger $log,
        private readonly IdempotencyStore $idempotency,
        private readonly RateLimiter $rateLimiter,
        private readonly ClientIpResolver $ips,
        private readonly \wpdb $wpdb,
        private readonly PaymentAggregationService $paymentAgg,
        private readonly CustomerRepository $customerRepo,
        private readonly ServiceRepository $serviceRepo,
        /**
         * Capability checker: fn(string $cap): bool.
         * Defaults to current_user_can(). Injected for testability.
         *
         * @var Closure(string):bool
         */
        private readonly ?Closure $capFn = null,
        /**
         * DST validator for booking reservation start_gmt fields.
         * When null, DST validation is skipped (backward-compat for tests that
         * don't inject it). Injected by AppointmentModule in M7.
         *
         * @see DstValidatorInterface
         * @see DstValidator — production implementation
         */
        private readonly ?DstValidatorInterface $dstValidator = null,
        /**
         * The request's single transaction owner. Production passes
         * Plugin::transactionRunner(); null builds a private runner on $wpdb, kept
         * only so tests that predate the runner can still construct the pipeline.
         */
        ?TransactionRunner $tx = null,
        /** Named locks per employee, taken before the write transaction. Shares $tx. */
        ?EmployeeBookingLock $employeeLocks = null,
        /** Which employees a write must lock. */
        ?EmployeeLockPlanner $lockPlanner = null,
        /** Slot check by start instant. Must wrap the same AvailabilityCalculator. */
        ?SlotMatcher $slots = null,
        /**
         * The only source of trusted proxy CIDRs. Production passes
         * Plugin::trustedProxies(); null reads the same option through get_option().
         */
        private readonly ?TrustedProxies $trustedProxies = null,
        /** Times of written and pending reservations. Same site zone as $slots. */
        ?ReservationTimes $reservationTimes = null,
        /**
         * Initial status for a public-actor create. Production passes a real
         * instance wired to SettingsAdapter; null builds one over a fresh SettingsAdapter
         * (same pattern as the other optional trailing deps in this constructor).
         */
        ?PublicBookingStatusPolicy $publicStatusPolicy = null,
        /**
         * Staff scope of the viewer (capability spec D5). Null only in unit tests that predate it.
         * Every production construction must pass it: BookingScopeWiringTest checks the wiring,
         * and StaffScopeWiringGuardTest checks the source. A public actor ignores it.
         */
        private readonly ?BookingScopeSource $scope = null,
        /**
         * The current WordPress user id, which namespaces staff idempotency keys (decision 21).
         * Defaults to get_current_user_id(). Injected for testability.
         *
         * @var Closure():int|null
         */
        ?Closure $currentUserId = null,
        private readonly FormFields $formFields = new FormFields(),
        private readonly BookingTerms $terms = new BookingTerms(new SettingsAdapter()),
        /**
         * What other services know about these employees around these moments is read here: nobody
         * may wait for a network under the locks.
         *
         * @var Closure(list<int>, list<\DateTimeImmutable>):void|null
         */
        private readonly ?Closure $beforeLocks = null,
        /** Only the public route passes one: staff may book as much as they like. */
        private readonly ?OpenVisitLimit $openVisits = null,
    ) {
        $this->tx            = $tx ?? new TransactionRunner($wpdb);
        $this->employeeLocks = $employeeLocks ?? new EmployeeBookingLock($wpdb, $this->tx);
        $this->lockPlanner   = $lockPlanner ?? new EmployeeLockPlanner();
        $this->slots         = $slots ?? new SlotMatcher($availability, $serviceRepo);
        $this->reservationTimes = $reservationTimes ?? new ReservationTimes();
        $this->publicStatusPolicy = $publicStatusPolicy ?? new PublicBookingStatusPolicy(new SettingsAdapter());
        $this->currentUserId = $currentUserId ?? static fn (): int =>
            function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
    }

    /**
     * Entry point for POST /minpin/v1/bookings, PUT /minpin/v1/bookings/{id} and the public booking route.
     *
     * $actor decides the write rules. null means BookingWriteActor::admin(),
     * the behaviour every caller had before actors existed.
     *
     * @param WP_REST_Request    $req   Incoming REST request.
     * @param ?BookingWriteActor $actor Who writes; null → admin.
     */
    public function createOrUpdate(WP_REST_Request $req, ?BookingWriteActor $actor = null): WP_REST_Response|WP_Error
    {
        $actor ??= BookingWriteActor::admin();
        $this->lockedScope = null;
        $this->claimLease  = null;
        $this->formAnswers = null;
        $this->consentGiven = false;
        $this->origin       = self::originOf($req, $actor);

        // Step 1 — Rate limit gate
        $rateLimitError = $this->rateLimitGate($req, $actor);
        if ($rateLimitError !== null) {
            return $rateLimitError;
        }

        // Step 1b — keys this actor may not send
        $params = $req->get_params();
        $forbiddenKeysError = $this->forbiddenKeysGate($params, $actor);
        if ($forbiddenKeysError !== null) {
            return $forbiddenKeysError;
        }

        // Step 3 — Permission check; the public route decides access itself.
        // Before the claim (decision 21): a replay is authorized like a fresh write, and a
        // refused request has claimed nothing, so there is nothing to release.
        if ($actor->requiresCapability()) {
            $permissionError = $this->permissionCheck();
            if ($permissionError !== null) {
                return $permissionError;
            }
        }

        // Step 2 — Idempotency check
        $idempotencyOutcome = $this->idempotencyCheck($req, $actor);
        if ($idempotencyOutcome !== null) {
            return $idempotencyOutcome;
        }

        // Step 4 — Payload validation
        $validationError = $this->validatePayload($params) ?? $this->requireConsent($params, $actor) ?? $this->acceptFormAnswers($params, $actor);
        if ($validationError !== null) {
            $this->releaseIdempotencyClaim($req, $actor);
            return $validationError;
        }

        // Steps 5-17 — employee locks, DB transaction, post-commit work.
        return $this->runTransaction($req, $params, $actor);
    }

    /** A browser signed in to the admin always sends the nonce; an application password never does. */
    private static function originOf(WP_REST_Request $req, BookingWriteActor $actor): BookingOrigin
    {
        return match (true) {
            $actor->isPublic()                          => BookingOrigin::Form,
            (string) $req->get_header('X-WP-Nonce') !== '' => BookingOrigin::Staff,
            default                                     => BookingOrigin::Api,
        };
    }

    /**
     * Step 1b — refuse payload keys the actor may not send: for the public actor
     * `id` would turn a create into an update of any booking, `status` would self-confirm,
     * `customer_id` / `coupon_id` would attach a foreign profile or an unknown coupon.
     *
     * @param array<string, mixed> $params
     */
    private function forbiddenKeysGate(array $params, BookingWriteActor $actor): ?WP_Error
    {
        $present = array_values(array_filter(
            $actor->forbiddenPayloadKeys(),
            static fn (string $key): bool => array_key_exists($key, $params),
        ));
        if ($present === []) {
            return null;
        }

        return new WP_Error(
            'rest_invalid_param',
            /* translators: %s: names of fields */
            sprintf(__('These fields cannot be sent: %s.', 'minpin'), implode(', ', $present)),
            ['status' => 400, 'params' => $present],
        );
    }

    // -----------------------------------------------------------------------
    // Step 1 — Rate limit gate
    // -----------------------------------------------------------------------

    /**
     * Check the per-IP rate limit for write requests.
     *
     * Bucket is keyed by HTTP method + route + client IP so that PUT, DELETE,
     * and POST have independent quotas (SF1 fix).
     * Limit: 20 requests per 3600 s per {method}:{route}:{ip}.
     *
     * On exceeded: returns 429 with Retry-After header set from the RateLimitDecision
     * (SF2 fix).
     *
     * @return WP_Error|null  WP_Error (429) on exceeded, null to continue.
     */
    private function rateLimitGate(WP_REST_Request $req, BookingWriteActor $actor): ?WP_Error
    {
        $userId = $actor->isPublic() ? 0 : ($this->currentUserId)();
        $who    = $userId > 0 ? 'user-' . $userId : ClientIpResolver::network($this->ips->resolve($_SERVER, $this->trustedProxies()));
        $method = strtoupper($req->get_method() ?? 'POST');
        $route  = $req->get_route() ?? '/bookings';
        $bucket = $method . ':' . $route . ':' . $who;

        $decision = $this->rateLimiter->check($bucket, $userId > 0 ? self::STAFF_RATE_LIMIT_MAX : self::RATE_LIMIT_MAX, self::RATE_LIMIT_WINDOW);

        if (!$decision->allowed) {
            $error = \MinPin\WordPress\Rest\ErrorFactory::rateLimited('ip', $decision->retryAfter);
            // SF2: Add Retry-After header on 429 responses so clients know when to retry.
            // WP_Error doesn't carry response headers — the Retry-After value is in error data
            // (retry_after key) so the REST API dispatch layer or a middleware can set the header.
            return $error;
        }

        return null;
    }

    // -----------------------------------------------------------------------
    // Step 2 — Idempotency check
    // -----------------------------------------------------------------------

    /**
     * If an Idempotency-Key header is present:
     *  - ACQUIRED     → continue; finalize() after COMMIT.
     *  - HIT          → return cached response with Idempotency-Replayed: true header.
     *  - IN_PROGRESS  → return 409 minpin_idempotency_in_progress.
     *  - CONFLICT     → return 422 minpin_idempotency_conflict.
     *
     * @return WP_REST_Response|WP_Error|null
     *   WP_REST_Response on HIT, WP_Error on IN_PROGRESS/CONFLICT, null to continue.
     */
    private function idempotencyCheck(WP_REST_Request $req, BookingWriteActor $actor): WP_REST_Response|WP_Error|null
    {
        $key = $this->idempotencyKey($req, $actor);
        if ($key === null) {
            return null;
        }

        $requestHash = IdempotencyStore::buildFingerprint(
            $req->get_method() ?? 'POST',
            $req->get_route() ?? '/',
            $req->get_body() ?? '',
        );
        $claim = $this->idempotency->claim($key, $requestHash, IdempotencyStore::LEASE_SECONDS);
        $this->claimLease = $claim->lease;

        return match ($claim->kind) {
            IdempotencyClaim::ACQUIRED    => null,
            IdempotencyClaim::CONFLICT    => \MinPin\WordPress\Rest\ErrorFactory::idempotencyConflict(),
            IdempotencyClaim::IN_PROGRESS => \MinPin\WordPress\Rest\ErrorFactory::idempotencyInProgress(),
            IdempotencyClaim::HIT         => $this->authorizedReplay($claim, $actor),
            default                       => null,
        };
    }

    /**
     * The key under which this write is claimed and finalized: the Idempotency-Key header
     * with the actor's prefix, so public keys never collide with staff keys.
     * Null when the client sent no key.
     */
    private function idempotencyKey(WP_REST_Request $req, BookingWriteActor $actor): ?string
    {
        $key = $req->get_header('idempotency-key');
        if ($key === null || $key === '') {
            return null;
        }
        // Decision 21: a staff key is per user, so one user can never replay another's response.
        // IdempotencyStore stores a key longer than its column as its sha256 (PR #64).
        $prefix = $actor->isPublic() ? $actor->idempotencyKeyPrefix() : 'staff:' . ($this->currentUserId)() . ':';

        return $prefix . $key;
    }

    /**
     * Decision 21: a cached staff response is replayed only if the viewer may still see the booking.
     * Unlinked, reassigned or deleted → 404, exactly what a fresh read would answer.
     * $this->bookings is the pipeline's unscoped repository, so this check is the only filter.
     */
    private function authorizedReplay(IdempotencyClaim $claim, BookingWriteActor $actor): WP_REST_Response|WP_Error
    {
        $scope = $this->staffScope($actor);
        if ($scope !== null && !$scope->isUnrestricted()) {
            $cached  = json_decode((string) $claim->cachedBody, associative: true);
            $id      = is_array($cached) ? (int) ($cached['id'] ?? 0) : 0;
            $booking = $id > 0 ? $this->bookings->findByIdFresh($id) : null;
            if ($booking === null || !$scope->allowsBooking($booking)) {
                return ErrorFactory::bookingNotFound();
            }
        }

        $response = $this->buildReplayResponseFromClaim($claim);
        if ($scope !== null && !$scope->isUnrestricted()) {
            // A body cached while this user was unrestricted still carries the profile id.
            $data = $response->get_data();
            $response->set_data(is_array($data) ? self::withoutProfileId($data) : $data);
        }

        return $response;
    }

    /**
     * A restricted writer never receives the matched customer profile id:
     * the profile is site-wide, so its id would let them test which contact belongs to
     * which named booking. Same rule as BookingsSerializer for a scoped viewer.
     *
     * @param array<string, mixed> $data a serialized booking
     * @return array<string, mixed>
     */
    private static function withoutProfileId(array $data): array
    {
        if (array_key_exists('customer_id', $data)) {
            $data['customer_id'] = null;
        }
        if (isset($data['customer']) && is_array($data['customer']) && array_key_exists('id', $data['customer'])) {
            $data['customer']['id'] = null;
        }

        return $data;
    }

    /**
     * The viewer's staff scope (capability spec D5), or null for a public write, which the
     * public route itself authorizes. A staff writer with no scope source gets deny-all
     *: omitted wiring never means unrestricted.
     */
    private function staffScope(BookingWriteActor $actor): ?BookingScope
    {
        if ($actor->isPublic()) {
            return null;
        }

        return $this->lockedScope ?? $this->scope?->current() ?? BookingScope::denyAll();
    }

    /**
     * Re-resolves the staff scope inside the write's transaction from rows read with locking reads
     * held until COMMIT: an unlink, a trash or a schedule rewrite that
     * committed after the pre-transaction checks is read here, and one that comes later waits for
     * this write. Every scope check of the attempt then uses this result (staffScope()). A failed
     * locking read throws, so the runner rolls back. So does a database session that changed since
     * the transaction opened: locks taken after a reconnect are not held.
     */
    private function lockStaffScope(BookingWriteActor $actor): void
    {
        $this->lockedScope = null;
        if ($actor->isPublic()) {
            return;
        }
        $locked = $this->scope?->currentLocked() ?? BookingScope::denyAll();
        $this->tx->assertSameSession();
        $this->lockedScope = $locked;
    }

    /**
     * The write did not commit: drop this request's idempotency placeholder, claimed under
     * idempotencyKey() and the request fingerprint, so a retry with the same key runs again
     *. No key → nothing was claimed. A failing release is logged and never
     * replaces the error the caller is about to return.
     */
    private function releaseIdempotencyClaim(WP_REST_Request $req, BookingWriteActor $actor): void
    {
        $key = $this->idempotencyKey($req, $actor);
        if ($key === null) {
            return;
        }

        try {
            $this->idempotency->release(
                $key,
                IdempotencyStore::buildFingerprint(
                    $req->get_method() ?? 'POST',
                    $req->get_route() ?? '/',
                    $req->get_body() ?? '',
                ),
                $this->claimLease,
            );
        } catch (\Throwable $e) {
            Log::error('MinPin idempotency release error: ' . $e->getMessage());
        }
    }

    /**
     * Build the WP_REST_Response for an idempotency claim HIT.
     */
    private function buildReplayResponseFromClaim(IdempotencyClaim $claim): WP_REST_Response
    {
        $data = json_decode((string) $claim->cachedBody, associative: true) ?? [];
        $response = new WP_REST_Response($data, (int) $claim->cachedStatus);
        $response->header('Idempotency-Replayed', 'true');
        return $response;
    }

    // -----------------------------------------------------------------------
    // Step 3 — Permission check
    // -----------------------------------------------------------------------

    /**
     * Require that the caller has minpin_manage_bookings.
     *
     * One manage capability per resource covers create/update/delete (capability
     * spec D1). The former minpin_create_bookings alternative was granted to nobody
     * and declared nowhere, and the 403 told the client to acquire it.
     *
     * Uses the injected capFn or falls back to current_user_can().
     *
     * @return WP_Error|null  403 WP_Error on failure, null to continue.
     */
    private function permissionCheck(): ?WP_Error
    {
        if ($this->currentUserCan('minpin_manage_bookings')) {
            return null;
        }

        return ErrorFactory::insufficientCapability('minpin_manage_bookings');
    }

    /** The injected capability checker ($capFn), or current_user_can(). */
    private function currentUserCan(string $capability): bool
    {
        $can = $this->capFn ?? static fn (string $cap): bool =>
            function_exists('current_user_can') && current_user_can($cap);

        return $can($capability);
    }

    // -----------------------------------------------------------------------
    // Step 4 — Payload validation
    // -----------------------------------------------------------------------

    /**
     * Validate that the incoming payload has the required fields and correct types.
     *
     * Required on create: service_id (int > 0) and reservations (array).
     * On update (id present) only the id is strictly required; other fields are
     * validated only when supplied.
     *
     * @param array<string, mixed> $params
     * @return WP_Error|null  400 on validation failure, null to continue.
     */
    private function validatePayload(array $params): ?WP_Error
    {
        $isUpdate = isset($params['id']) && (int) $params['id'] > 0;

        if (!$isUpdate) {
            // Create path: service_id required.
            if (empty($params['service_id']) || (int) $params['service_id'] <= 0) {
                return new WP_Error(
                    'rest_invalid_params',
                    'service_id is required and must be a positive integer.',
                    ['status' => 400, 'param' => 'service_id']
                );
            }
        }

        // reservations must be an array when present, on create and on update: on an update a
        // string or integer would otherwise reach the differ as "no reservations" and delete every
        // stored one. null is not a value here — an update sending null keeps them.
        if (isset($params['reservations']) && !is_array($params['reservations'])) {
            return new WP_Error(
                'rest_invalid_param',
                'reservations must be an array.',
                ['status' => 400, 'param' => 'reservations']
            );
        }

        // status must be a valid BookingStatus value when supplied.
        if (isset($params['status'])) {
            if (\MinPin\Modules\Appointment\Enums\BookingStatus::tryFrom((string) $params['status']) === null) {
                return new WP_Error(
                    'rest_invalid_params',
                    /* translators: %s: status */
                    sprintf(__('Invalid status value: "%s".', 'minpin'), $params['status']),
                    ['status' => 400, 'param' => 'status']
                );
            }
        }

        if (isset($params['cancellation'])) {
            $sent   = $params['cancellation'];
            $reason = is_array($sent) ? ($sent['reason'] ?? '') : null;
            $note   = is_array($sent) ? ($sent['note'] ?? '') : null;
            if (!is_string($reason)
                || !is_string($note)
                || ($reason !== '' && !in_array(CancelReason::tryFrom($reason), CancelReason::forStaff(), true))
                || mb_strlen($note) > Cancellation::NOTE_LENGTH
                || ($params['status'] ?? null) !== BookingStatus::Cancelled->value
            ) {
                return new WP_Error(
                    'rest_invalid_param',
                    __('The reason for the cancellation is not valid.', 'minpin'),
                    ['status' => 400, 'param' => 'cancellation']
                );
            }
        }

        return null;
    }

    /** @param array<string, mixed> $payload its `cancellation` passed validatePayload() */
    private function staffCancellation(array $payload): Cancellation
    {
        $sent = $payload['cancellation'] ?? [];

        return new Cancellation(
            CancelledBy::Staff,
            $this->currentUserId(),
            CancelReason::tryFrom($sent['reason'] ?? ''),
            Cancellation::cleanNote($sent['note'] ?? ''),
            filter_var($sent['show_to_customer'] ?? false, FILTER_VALIDATE_BOOLEAN),
        );
    }

    /**
     * Step 4a — a visitor accepts the terms page before booking; staff book without it.
     *
     * @param array<string, mixed> $params
     */
    private function requireConsent(array $params, BookingWriteActor $actor): ?WP_Error
    {
        $page = $actor->isPublic() ? $this->terms->page() : null;
        if ($page === null) {
            return null;
        }
        $this->consentGiven = ($params['terms_accepted'] ?? null) === true;

        // The page goes along: a form from a page cache may not know about it yet.
        return $this->consentGiven ? null : ErrorFactory::custom(
            'minpin_terms_not_accepted',
            __('Please accept the terms to book.', 'minpin'),
            400,
            ['params' => ['terms_accepted'], 'terms' => $page],
        );
    }

    /**
     * Step 4b — the questions add-ons put into the form are answered once, with a new booking.
     * Staff may leave the required ones empty: they often book without the customer at hand.
     *
     * @param array<string, mixed> $params
     */
    private function acceptFormAnswers(array $params, BookingWriteActor $actor): ?WP_Error
    {
        $sent = $params['form_fields'] ?? null;
        if (isset($params['id']) && (int) $params['id'] > 0) {
            return $sent === null
                ? null
                : ErrorFactory::custom('rest_invalid_param', 'form_fields can be sent only with a new booking.', 400, ['params' => ['form_fields']]);
        }

        $services = [(int) $params['service_id']];
        foreach ($params['reservations'] ?? [] as $reservation) {
            $services[] = is_array($reservation) ? (int) ($reservation['service_id'] ?? 0) : 0;
        }
        $answers = $this->formFields->accept($sent, $services, $actor->isPublic());
        if ($answers instanceof WP_Error) {
            return $answers;
        }
        $this->formAnswers = $answers;

        return null;
    }

    // -----------------------------------------------------------------------
    // Step 5 — Transaction wrapper
    // -----------------------------------------------------------------------

    /**
     * Steps 5-17: employee locks → transaction → post-commit work.
     *
     * Order, never reversed:
     *  1. non-locking pre-read of the booking being updated — the planner needs the
     *     employees and status it has now. Inside the transaction the booking is read
     *     again, fresh; if that read needs an employee this attempt does not hold, the
     *     attempt rolls back before writing and the cycle repeats with the union of
     *     employees, at most LOCK_PLAN_ATTEMPTS times;
     *  2. named locks for the employees whose capacity this write can occupy, ascending;
     *  3. the write transaction (steps 6-13) in TransactionRunner::runUnlessError();
     *  4. COMMIT, then the locks are released;
     *  5. post-commit work (steps 15-17) — it never turns a committed write into an error.
     *
     * @param WP_REST_Request      $req     Incoming request.
     * @param array<string, mixed> $payload Validated and normalized payload.
     * @param BookingWriteActor    $actor   Who writes.
     * @return WP_REST_Response|WP_Error
     */
    private function runTransaction(WP_REST_Request $req, array $payload, BookingWriteActor $actor): WP_REST_Response|WP_Error
    {
        $existing = null;
        if (isset($payload['id']) && (int) $payload['id'] > 0) {
            try {
                $found = $this->bookings->findById((int) $payload['id']);
            } catch (\Throwable $e) {
                $this->releaseIdempotencyClaim($req, $actor);
                return ErrorFactory::internal('minpin_booking_error', $e);
            }
            // Not found: plan as for a create; the read inside the transaction returns 404.
            $existing = $found instanceof Booking ? $found : null;
        }

        try {
            $employeeIds = $this->lockPlanner->employeeIdsToLock($payload, $existing);
        } catch (\Throwable $e) {
            // Planning reads the booking's reservations; nothing was locked or written yet.
            $this->releaseIdempotencyClaim($req, $actor);
            return ErrorFactory::internal('minpin_booking_error', $e);
        }

        if ($this->beforeLocks !== null && $employeeIds !== []) {
            try {
                ($this->beforeLocks)($employeeIds, self::startsOf($payload, $existing));
            } catch (\Throwable $e) {
                Log::error('MinPin: the busy time from outside was not read: ' . get_class($e));
            }
        }

        for ($attempt = 1; ; $attempt++) {
            try {
                $lockedIds = $employeeIds;
                $outcome   = $this->employeeLocks->withLocks(
                    $lockedIds,
                    fn () => $this->tx->runUnlessError(fn () => $this->stillClaimed($req, $actor, $this->writeInTransaction($payload, $actor, $lockedIds))),
                );
                break;
            } catch (EmployeeLockPlanChangedException $changed) {
                // The booking changed before our locks: the runner rolled back an attempt that
                // had written nothing, and the locks are released. Retry holding the union.
                if ($attempt >= self::LOCK_PLAN_ATTEMPTS) {
                    $this->releaseIdempotencyClaim($req, $actor);
                    return ErrorFactory::slotBusy();
                }
                $employeeIds = array_values(array_unique(array_merge($employeeIds, $changed->neededIds)));
                sort($employeeIds, SORT_NUMERIC);
            } catch (EmployeeLockTimeoutException) {
                // Another write holds this employee; nothing was opened or written.
                $this->releaseIdempotencyClaim($req, $actor);
                return ErrorFactory::slotBusy();
            } catch (AfterCommitException $e) {
                // COMMIT succeeded and an after-commit callback failed: the write exists, so it
                // answers like a committed write (2xx, finalize) and the claim keeps protecting it.
                // Leave the loop: retrying would execute a committed write a second time.
                Log::error('MinPin booking after-commit callback failed: ' . $e->getPrevious()?->getMessage());
                $outcome = $e->result;
                break;
            } catch (\Throwable $e) {
                // Nothing was committed: the runner rolled back (or never started); the locks are released.
                $this->releaseIdempotencyClaim($req, $actor);
                return ErrorFactory::internal('minpin_booking_error', $e);
            }
        }

        if ($outcome instanceof WP_Error) {
            // The runner rolled back: nothing of this write exists, so the client may retry.
            $this->releaseIdempotencyClaim($req, $actor);
            return $outcome;
        }

        return $this->finishAfterCommit($req, $payload, $outcome, $actor);
    }

    /**
     * @param array<string, mixed> $payload
     * @return list<\DateTimeImmutable>
     */
    private static function startsOf(array $payload, ?Booking $existing): array
    {
        $starts = array_map(static fn (Reservation $visit): \DateTimeImmutable => $visit->getStart()->getUtc(), $existing?->getReservations() ?? []);
        foreach (is_array($payload['reservations'] ?? null) ? $payload['reservations'] : [] as $dto) {
            $sent = is_array($dto) ? ($dto['start_gmt'] ?? null) : null;
            // A wrong time is refused later, by the check of the slot.
            $start = is_string($sent) ? date_create_immutable($sent, new \DateTimeZone('UTC')) : false;
            if ($start !== false) {
                $starts[] = $start;
            }
        }

        return array_values($starts);
    }

    /**
     * The last step of the write transaction: a request that outlived its idempotency lease may
     * have been retried under the same key, and only one of the two may commit. A lost claim
     * turns the outcome into an error, so the runner rolls this write back.
     */
    private function stillClaimed(WP_REST_Request $req, BookingWriteActor $actor, BookingWriteOutcome|WP_Error $outcome): BookingWriteOutcome|WP_Error
    {
        $key = $this->idempotencyKey($req, $actor);
        if ($outcome instanceof WP_Error || $key === null || $this->claimLease === null) {
            return $outcome;
        }
        $hash = IdempotencyStore::buildFingerprint($req->get_method() ?? 'POST', $req->get_route() ?? '/', $req->get_body() ?? '');

        return $this->idempotency->extend($key, $hash, $this->claimLease, self::IDEMPOTENCY_TTL)
            ? $outcome
            : ErrorFactory::idempotencyInProgress();
    }

    /**
     * Steps 6-13, inside the runner's transaction and under the employee locks.
     *
     * A returned WP_Error makes the runner roll back. A Throwable propagates after the
     * rollback. Never catch-and-continue here: the runner has no rollback-only mark, so a
     * swallowed exception would let partial work commit.
     *
     * @param array<string, mixed> $payload
     * @param int[]                $lockedEmployeeIds employee locks this attempt holds
     * @throws EmployeeLockPlanChangedException when the booking, read fresh, needs an employee
     *                                          lock this attempt does not hold; nothing is
     *                                          written before the throw
     */
    private function writeInTransaction(array $payload, BookingWriteActor $actor, array $lockedEmployeeIds): BookingWriteOutcome|WP_Error
    {
        // Step 5a — the staff grant, re-read under lock before anything is read or written.
        $this->lockStaffScope($actor);

        // Step 7 — Load or new Booking. An update reads the booking fresh under the locks:
        // the identity map still holds the pre-lock read.
        $bookingOutcome = $this->loadOrNewBooking($payload);
        if ($bookingOutcome instanceof WP_Error) {
            return $bookingOutcome;
        }
        $booking = $bookingOutcome;

        // Step 7b — the lock plan must cover the booking as it is now.
        if (!$booking->isNew()) {
            $neededIds = $this->lockPlanner->employeeIdsToLock($payload, $booking);
            if (array_diff($neededIds, $lockedEmployeeIds) !== []) {
                throw new EmployeeLockPlanChangedException($neededIds);
            }
        }

        // Step 7c — staff scope (capability spec D3/D5). Public writes are authorized by the
        // public route itself. An existing booking outside the viewer's scope does not exist for them.
        $scope = $this->staffScope($actor);
        if ($scope !== null && !$scope->isUnrestricted() && !$booking->isNew() && !$scope->allowsBooking($booking)) {
            return ErrorFactory::bookingNotFound();
        }

        // For the activity log and the events: the next steps change the entity.
        $loaded = self::auditedFields($booking);
        $before = $booking->isNew() ? null : BookingBefore::of($booking);

        // Step 6 — Customer match/create. After the plan check, so an aborted attempt writes nothing.
        $customer = $this->matchOrCreateCustomer($payload, $actor);

        // Step 8 — Coupon lock check
        $couponOutcome = $this->resolveCoupon($payload, $booking);
        if ($couponOutcome instanceof WP_Error) {
            return $couponOutcome;
        }
        $couponChanged = !$booking->isNew()
            && (array_key_exists('coupon_code', $payload) || array_key_exists('coupon_id', $payload))
            && ($booking->getCouponId() ?: null) !== $couponOutcome?->id;
        // A visitor cannot take an expired or used-up coupon; an administrator may grant one.
        if ($actor->isPublic() && $couponOutcome !== null && !$this->coupons->isValid($couponOutcome)) {
            /* translators: %s: coupon code */
            return ErrorFactory::couponInvalid(sprintf(__("Coupon '%s' has expired or reached its usage limit.", 'minpin'), $couponOutcome->code));
        }

        // Step 9 — Reservation diff + slot validation
        // Spec D2: an OfferedSlot actor sends an offered slot and the server owns its end. Without
        // end_gmt every reservation of this write, written and pending alike, ends at start + the
        // effective duration (ReservationTimes), so the stored row and the checked window agree.
        $payload = $this->withoutPayloadEnds($payload, $actor);
        $existingReservations = $booking->isNew() ? [] : ($booking->getReservations() ?? []);
        if (!$booking->isNew() && (!array_key_exists('reservations', $payload) || $payload['reservations'] === null)) {
            // An update that does not send reservations (or sends null) keeps them: a status change
            // from the bookings list sends only `status`. Only an explicit list — even [] — replaces them.
            // Keys follow Booking::getReservations(), the order the booking response lists them, so a
            // revival error's reservation_index points into that list.
            $diff = new ReservationDiff([], [], [], array_values($existingReservations));
        } else {
            $incomingDtos = $payload['reservations'] ?? [];
            $diff = $this->differ->diff($existingReservations, is_array($incomingDtos) ? $incomingDtos : []);
        }

        // Step 9a — every reservation this write creates, changes or deletes must be in scope,
        // before and after the change; a status change touches every reservation; the booking
        // must stay visible.
        if ($scope !== null && !$scope->isUnrestricted()) {
            $scopeError = $this->scopeGate($scope, $diff, $payload, $this->changesStatus($payload, $booking));
            if ($scopeError !== null) {
                return $scopeError;
            }
            $nameError = $this->scopedCustomerNameError($payload, $booking);
            if ($nameError !== null) {
                return $nameError;
            }
        }

        $diffOutcome = $this->validateReservationDiff($diff, $booking, $payload, $actor);
        if ($diffOutcome instanceof WP_Error) {
            return $diffOutcome;
        }
        $breakOverrides = $diffOutcome;

        // Step 10 — Price recompute. Only a create or an update that sends a key which
        // affects price is re-priced; any other update (a status change from the bookings list)
        // keeps the stored subtotal / discount / total — see writeAffectsPrice().
        // $pricedCreates: the priced stand-ins of $diff->toCreate, whose money the inserts carry.
        $pricedCreates = [];
        if ($this->writeAffectsPrice($booking, $payload)) {
            $priceOutcome = $this->recomputePrice($booking, $diff, $couponOutcome, $payload);
            if ($priceOutcome instanceof WP_Error) {
                return $priceOutcome;
            }
            $pricedCreates = $priceOutcome;
        }

        // A visitor's coupon must discount something: otherwise the booking would be saved at the
        // full price and still use the coupon up. An administrator may attach it anyway.
        if ($actor->isPublic() && $couponOutcome !== null && !$this->couponCoversAny($couponOutcome, $pricedCreates)) {
            /* translators: %s: coupon code */
            return ErrorFactory::couponInvalid(sprintf(__("Coupon '%s' does not apply to the selected service or date.", 'minpin'), $couponOutcome->code));
        }

        // The initial status is resolved once per attempt into a local variable and
        // threaded through both the FSM check and the write below — resolving it twice (once
        // per former call site) would risk double-logging the degraded-payment warning; a
        // local variable, read once after executeOrderedWrites() below, rules that out by
        // construction (no shared mutable state between the two call sites).
        $statusDecision = $booking->isNew() ? $this->resolveInitialStatus($booking, $payload, $actor) : null;
        $initialStatus  = $statusDecision?->status;

        // Step 11 — FSM transition validation
        $fsmError = $this->validateFsmTransition($booking, $payload, $initialStatus);
        if ($fsmError !== null) {
            return $fsmError;
        }

        // Capture state BEFORE writes (needed for coupon increment guard + event dispatch)
        $isNewBooking           = $booking->isNew();
        $statusBeforeTransition = $isNewBooking ? null : $booking->getStatus();

        if ($statusDecision?->paymentDueMinutes !== null) {
            $booking->setPaymentDueGmt(gmdate('Y-m-d H:i:s', time() + $statusDecision->paymentDueMinutes * 60));
        }

        // Step 12 — Ordered DB writes (suppressEvents=true — events fire post-commit)
        $deletedReservations = $this->executeOrderedWrites($booking, $diff, $customer, $payload, $actor, $pricedCreates, $initialStatus, $loaded);

        // Step 12b — a public create that degraded to pending for lack of a gateway (spec D4
        // §0.1) logs exactly once per attempt, now that the booking has its id.
        if ($statusDecision?->degradedPaymentWarning === true && $booking->getId() !== null) {
            $this->log->log(
                entityType: 'booking',
                entityId: (int) $booking->getId(),
                action: 'public_booking_payment_degraded',
                description: new ActivityNote('payment_no_gateway'),
                moduleType: 'appointment',
                actorType: 'system',
            );
        }

        // Step 12c — a visitor may not hold an endless number of unpaid visits.
        $tooMany = $isNewBooking && $actor->isPublic()
            ? $this->openVisits?->refusal($booking, $this->ips->resolve($_SERVER, $this->trustedProxies()))
            : null;
        if ($tooMany !== null) {
            return $tooMany; // the runner rolls back
        }

        // Step 13 — one use of the coupon is held from now on, under the coupon row lock (D14)
        $couponUsageError = $this->holdCouponUsage($booking, $couponOutcome, $statusBeforeTransition, $actor, $couponChanged);
        if ($couponUsageError !== null) {
            return $couponUsageError; // the runner rolls back and returns this error
        }

        // Step 13b — reservations booked over an allowed break. Logged inside the
        // transaction like the g.5 booking entry of executeOrderedWrites(): they commit with the write.
        $this->logBreakOverrides($booking, $breakOverrides, $actor);

        // Step 13c — the committed snapshot, read whole while the locks are still held.
        $snapshot = $this->snapshotInTransaction($booking);

        $answersError = $this->formAnswers?->save($snapshot);
        if ($answersError !== null) {
            return $answersError; // the runner rolls back: no answers, no booking
        }

        // Step 14 — the runner commits when this method returns.
        return new BookingWriteOutcome($snapshot, $isNewBooking, $statusBeforeTransition, $deletedReservations, $before);
    }

    /**
     * The booking as this write leaves it, re-read inside the transaction with its final
     * reservation list loaded.
     *
     * The in-memory entity cannot be used: a create holds the `new Booking()` that save() put in
     * the identity map, with no reservations loader while g.4 inserts the rows without attaching
     * them; an update holds the reservations loaded before the writes, so it still lists the rows
     * g.1 deleted and misses the ones g.4 inserted. A re-read after COMMIT cannot be
     * used either: the locks are released by then, so a concurrent write may already have moved
     * the booking, and findByIdFresh() reads the reservations in a second query, so the booking
     * row and its reservations could even come from two different versions.
     *
     * Read here, under the employee and scope locks and in the same transaction, both queries
     * see this write and nothing a concurrent writer commits later; the reservations are loaded
     * now so the lazy loader never runs after COMMIT. The response, the idempotency cache and
     * the domain events all use this snapshot. A booking that cannot be read back throws, so
     * the runner rolls the write back instead of committing a booking it cannot describe.
     */
    private function snapshotInTransaction(Booking $booking): Booking
    {
        $id       = $booking->getId();
        $snapshot = $id !== null ? $this->bookings->findByIdFresh($id) : null;
        if (!$snapshot instanceof Booking) {
            throw new \RuntimeException('The booking just written could not be read back inside its transaction.');
        }
        $snapshot->getReservations();

        return $snapshot;
    }

    /** Payload keys that change a booking's price, or that the price-drift guard checks (`totals`). */
    private const PRICE_KEYS = ['reservations', 'coupon_code', 'coupon_id', 'totals'];

    /**
     * True when this write must re-price the booking: every create, and an update that sends
     * one of PRICE_KEYS. A status-only update keeps the stored price — re-pricing a committed
     * booking would apply the coupon's current terms, or drop the discount of a deleted coupon
     * while coupon_id stays. Other keys (status, customer, customer_id) do not affect price.
     *
     * @param array<string, mixed> $payload
     */
    private function writeAffectsPrice(Booking $booking, array $payload): bool
    {
        if ($booking->isNew()) {
            return true;
        }

        foreach (self::PRICE_KEYS as $key) {
            if (array_key_exists($key, $payload)) {
                return true;
            }
        }

        return false;
    }

    /** @param \MinPin\Modules\Appointment\Entities\Reservation[] $reservations */
    private function couponCoversAny(\MinPin\Modules\Appointment\Entities\CouponData $coupon, array $reservations): bool
    {
        foreach ($reservations as $reservation) {
            if ($this->coupons->appliesToVisit($coupon, $reservation->getServiceId(), $reservation->getStart()->getUtc())) {
                return true;
            }
        }

        return false;
    }

    /**
     * Steps 15-17, after COMMIT and after the employee locks are released.
     * Failures here are logged and never convert the committed write into an error.
     *
     * @param array<string, mixed> $payload
     */
    private function finishAfterCommit(
        WP_REST_Request $req,
        array $payload,
        BookingWriteOutcome $outcome,
        BookingWriteActor $actor,
    ): WP_REST_Response {
        $booking = $outcome->booking;

        $idempotencyKey  = $this->idempotencyKey($req, $actor);
        $idempotencyHash = $idempotencyKey !== null
            ? IdempotencyStore::buildFingerprint(
                $req->get_method() ?? 'POST',
                $req->get_route() ?? '/',
                $req->get_body() ?? '',
            )
            : null;

        // The booking as committed, with its final reservations, read inside the transaction under
        // the locks (snapshotInTransaction()). No re-read here: the locks are released, so a
        // concurrent write may have moved the booking since.

        // Step 17 — Serialize; Step 15 — idempotency store, isolated (BLOCKER 4 fix). Before the
        // events: they send mail, and a request that dies there must already have stored its answer,
        // or a retry would find the key unanswered although the booking exists.
        $response = $this->buildSuccessResponseIsolated($booking, $payload, $actor, $idempotencyKey, $idempotencyHash);

        // Step 16 — Dispatch domain events OUTSIDE TX — BLOCKER 4 fix
        try {
            // reservation.deleted events were suppressed inside the TX (BLOCKER 3 fix).
            foreach ($outcome->deletedReservations as $deletedRes) {
                $deletedEvent = new \stdClass();
                $deletedEvent->reservation = $deletedRes;
                $this->events->dispatch('reservation.deleted', $deletedEvent);
            }

            $this->dispatchEvents($booking, $payload, $outcome->isNew, $outcome->statusBefore, $outcome->before);
        } catch (\Throwable $e) {
            // Log but do not convert to 500 — mutation succeeded.
            Log::error('MinPin post-commit event dispatch error: ' . $e->getMessage());
        }

        return $response;
    }

    /**
     * Initial status for a new booking (spec D4 for the public actor; unchanged admin
     * behaviour otherwise). Only meaningful when $booking->isNew() — callers must check
     * that first, as writeInTransaction() already does. Called at most once per write
     * attempt; the returned decision is threaded through the FSM check and the write
     * instead of calling this a second time, so a degraded-payment warning is logged
     * exactly once (see writeInTransaction()).
     *
     * @param array<string, mixed> $payload
     */
    private function resolveInitialStatus(Booking $booking, array $payload, BookingWriteActor $actor): PublicBookingStatusDecision
    {
        if (!$actor->isPublic()) {
            $status = isset($payload['status'])
                ? BookingStatus::from((string) $payload['status'])
                : BookingStatus::Draft;

            return new PublicBookingStatusDecision($status, false);
        }

        return $this->publicStatusPolicy->resolve($booking->getTotal());
    }

    // -----------------------------------------------------------------------
    // Step 12 — Ordered DB writes
    // -----------------------------------------------------------------------

    /**
     * Execute DB writes in the strict order mandated by spec §5.1 §(g):
     *  g.1 ReservationRepo.delete(suppressEvents=true) for each toDelete
     *  g.2 ReservationRepo.save(suppressEvents=true) for each toUpdate
     *  g.3 BookingRepo.save($booking, suppressEvents=true) — assigns id on new
     *  g.4 ReservationRepo.save(suppressEvents=true) for each toCreate (needs booking_id from g.3)
     *  g.5 ActivityLogger.log('booking', ...)
     *
     * Runs inside the TransactionRunner transaction opened by runTransaction(), under
     * the employee locks. Events are suppressed (suppressEvents=true) so they fire only after COMMIT.
     * Returns the list of deleted Reservation entities for post-commit event dispatch.
     *
     * @param array<string, mixed> $payload
     * @param array<int, \MinPin\Modules\Appointment\Entities\Reservation> $pricedCreates priced stand-ins of
     *        $diff->toCreate, keyed like it (recomputePrice()); empty when the write was not re-priced
     * @param ?BookingStatus $initialStatus the status resolveInitialStatus() already computed for
     *        this attempt when $booking->isNew(); null for an update (unused there)
     * @param array<string, mixed> $loaded auditedFields() of the booking as it was loaded
     * @return \MinPin\Modules\Appointment\Entities\Reservation[]  Reservations deleted in this write.
     */
    private function executeOrderedWrites(
        Booking $booking,
        \MinPin\Modules\Appointment\BookingService\ReservationDiff $diff,
        ?\MinPin\Core\Customers\Customer $customer,
        array $payload,
        BookingWriteActor $actor,
        array $pricedCreates,
        ?BookingStatus $initialStatus,
        array $loaded,
    ): array {
        // Another profile chosen by its id: the booking takes the name and contacts of the new customer.
        if (
            $customer !== null && !$booking->isNew() && !is_array($payload['customer'] ?? null)
            && $booking->getCustomerId() !== $customer->getId() && $this->profileFillsSnapshot($actor)
        ) {
            $booking->setCustomerName('');
            $booking->setCustomerEmail('');
            $booking->setCustomerPhone('');
        }

        // Apply customer id from resolved customer
        if ($customer !== null && $customer->getId() !== null) {
            $booking->setCustomerId($customer->getId());
        }

        // Apply the already-resolved initial status on create.
        if ($booking->isNew()) {
            $booking->setInitialStatus($initialStatus ?? BookingStatus::Draft);

            // When the booking was created, in UTC. Only a create sets it; a date
            // already on the entity is kept.
            if ($booking->getDateCreatedGmt() === null || $booking->getDateCreatedGmt() === '') {
                $booking->setDateCreatedGmt(gmdate('Y-m-d H:i:s'));
            }

            // Spec D3: who created the booking.
            $booking->setIsAdminBooking(!$actor->isPublic());
            $booking->setCreatedBy($actor->isPublic() ? null : $this->currentUserId());
            $booking->setOrigin($this->origin);
            if ($booking->isCancelled()) {
                $booking->setCancellation($this->staffCancellation($payload));
            }
            if ($this->consentGiven) {
                $booking->setTermsAcceptedGmt(gmdate('Y-m-d H:i:s'));
            }
        } elseif (isset($payload['status'])) {
            $newStatus = \MinPin\Modules\Appointment\Enums\BookingStatus::from((string) $payload['status']);
            if ($newStatus !== $booking->getStatus()) {
                $booking->transitionTo($newStatus);
                if ($booking->isCancelled()) {
                    $booking->setCancellation($this->staffCancellation($payload));
                }
            }
        }

        // Spec D5: snapshot the entered customer data on the booking row, for every actor.
        // Fields the request leaves empty come from the resolved profile (spec F45) — for the
        // admin actor only: a visitor's snapshot keeps what they typed, even when their email
        // matched someone else's profile.
        // A scoped staff writer is treated like the visitor here: a
        // customer matched by the email or phone they typed is linked, but its profile never fills
        // their snapshot — knowing a contact value must not reveal whose it is.
        $this->applyCustomerSnapshot($booking, $payload, $this->profileFillsSnapshot($actor) ? $customer : null);

        // Spec D2: "notes формы идут в booking.customer_notes, а не в заметки профиля" — the
        // note a visitor types belongs to THIS booking, not to their permanent profile (the
        // profile's own `notes` are written from customer.notes by mergeCustomerFields()).
        // Staff sends it as `customer_notes`; `internal_notes` is for staff only.
        $notes = $payload['notes'] ?? $payload['customer_notes'] ?? null;
        if ($notes !== null) {
            $booking->setCustomerNotes((string) $notes);
        }
        if (isset($payload['internal_notes'])) {
            $booking->setInternalNotes((string) $payload['internal_notes']);
        }

        // g.1 Delete removed reservations (suppress events — fire post-commit via BLOCKER 3 fix)
        $deletedReservations = [];
        foreach ($diff->toDelete as $reservation) {
            $this->reservations->delete($reservation, suppressEvents: true);
            $deletedReservations[] = $reservation;
        }

        // g.2 Update existing reservations (suppressEvents=true — events fire post-commit)
        foreach ($diff->toUpdate as $pair) {
            $existingRes = $pair['existing'];
            $incoming    = $pair['incoming'];
            $this->applyDtoToReservation($existingRes, $incoming);
            $this->reservations->save($existingRes, suppressEvents: true);
        }

        // An unchanged visit may still have a new discount: another coupon, or a price rule of the whole booking.
        foreach ($diff->unchanged as $unchangedRes) {
            if ($unchangedRes->hasChanges()) {
                $this->reservations->save($unchangedRes, suppressEvents: true);
            }
        }

        // g.3 Save booking (assigns id on new — toCreate needs it) (suppressEvents=true)
        $this->bookings->save($booking, suppressEvents: true);

        // g.4 Insert new reservations (now have booking_id) (suppressEvents=true)
        $bookingId = $booking->getId();
        foreach ($diff->toCreate as $position => $dto) {
            $newRes = $this->buildReservationFromDto($dto, (int) $bookingId);
            // The inserted row carries the money the pricing step computed for this reservation,
            // so the reservations add up to the booking total.
            if (isset($pricedCreates[$position])) {
                $this->copyReservationMoney($pricedCreates[$position], $newRes);
            }
            $this->reservations->save($newRes, suppressEvents: true);
        }

        // g.5 Activity log
        $action = isset($payload['id']) && (int) $payload['id'] > 0 ? 'updated' : 'created';
        if ($bookingId !== null) {
            $this->log->log(
                entityType: 'booking',
                entityId: $bookingId,
                action: $action,
                description: $action === 'created' ? new ActivityNote('booking_created') : new ActivityNote('booking_updated'),
                moduleType: 'appointment',
                actorType: $actor->activityActorType(),
                diff: AuditFields::withoutPrivateValues('booking', AuditDiff::diff(
                    $action === 'created' ? [] : $loaded,
                    $action === 'created'
                        ? ['status' => $booking->getStatus()->value]
                        : self::auditedFields($booking) + ($diff->toCreate !== [] || $diff->toUpdate !== [] || $diff->toDelete !== [] ? ['visits' => true] : []),
                )),
            );
        }

        return $deletedReservations;
    }

    /**
     * What the activity log compares; only the status is kept with its value.
     *
     * @return array<string, mixed>
     */
    private static function auditedFields(Booking $booking): array
    {
        return [
            'status'         => $booking->getStatus()->value,
            'customer_id'    => $booking->getCustomerId(),
            'customer_name'  => $booking->getCustomerName(),
            'customer_email' => $booking->getCustomerEmail(),
            'customer_phone' => $booking->getCustomerPhone(),
            'customer_notes' => $booking->getCustomerNotes(),
            'internal_notes' => $booking->getInternalNotes(),
            'cancel_reason'  => (string) $booking->getCancellation()?->reasonText(),
            'coupon_code'    => $booking->getCouponCode(),
            'total'          => $booking->getTotal()->getAmount(),
        ];
    }

    /**
     * Apply incoming DTO fields onto an existing Reservation entity.
     * Only mutable scalar fields are applied.
     *
     * @param array<string, mixed> $dto
     */
    private function applyDtoToReservation(
        \MinPin\Modules\Appointment\Entities\Reservation $reservation,
        array $dto,
    ): void {
        if (isset($dto['service_id'])) {
            $reservation->setServiceId((int) $dto['service_id']);
        }
        if (isset($dto['employee_id'])) {
            $reservation->setEmployeeId((int) $dto['employee_id']);
        }
        if (array_key_exists('location_id', $dto)) {
            $reservation->setLocationId($dto['location_id'] !== null ? (int) $dto['location_id'] : null);
        }
        if (isset($dto['capacity'])) {
            $reservation->setCapacity((int) $dto['capacity']);
        }
        // Times follow the start, the payload end and the service/employee duration.
        if (isset($dto['start_gmt']) || isset($dto['end_gmt']) || isset($dto['service_id']) || isset($dto['employee_id'])) {
            $this->applyReservationTimes(
                $reservation,
                $dto['start_gmt'] ?? $reservation->getStartGmt(),
                // Without a new start, keep the stored end — the same end the pending reservation
                // in validateReservationDiff() uses, so both block the same window.
                $dto['end_gmt'] ?? (isset($dto['start_gmt']) ? null : $reservation->getEndGmt()),
            );
        }
    }

    /**
     * Sync the DateTimeUtc start/end properties from DTO start_gmt/end_gmt strings.
     * Required before PriceCalculator::applyDiscounts() — the coupon path reads
     * $reservation->getStart()->getLocal() for date-sensitive applicability rules.
     * Without this sync, toCreate/toUpdate working reservations would carry the
     * DateTimeUtc::now() default set in Reservation::__construct(), silently using
     * the wrong date for coupon checks.
     *
     * @param array<string, mixed> $dto
     */
    private function syncReservationStartEndFromDto(
        \MinPin\Modules\Appointment\Entities\Reservation $reservation,
        array $dto,
    ): void {
        if (isset($dto['start_gmt']) && $dto['start_gmt'] !== '') {
            try {
                $reservation->setStart(
                    \MinPin\Core\ValueObjects\DateTimeUtc::fromLocalInput((string) $dto['start_gmt'], 'UTC'),
                );
            } catch (\Throwable) {
                // Keep the existing start; availability/validation will surface the bad value separately.
            }
        }
        if (isset($dto['end_gmt']) && $dto['end_gmt'] !== '') {
            try {
                $reservation->setEnd(
                    \MinPin\Core\ValueObjects\DateTimeUtc::fromLocalInput((string) $dto['end_gmt'], 'UTC'),
                );
            } catch (\Throwable) {
                // Same as above — non-fatal here.
            }
        }
    }

    /**
     * Build a new Reservation entity from an incoming DTO, assigning booking_id.
     *
     * @param array<string, mixed> $dto
     */
    private function buildReservationFromDto(array $dto, int $bookingId): \MinPin\Modules\Appointment\Entities\Reservation
    {
        $reservation = new \MinPin\Modules\Appointment\Entities\Reservation();
        $reservation->setBookingId($bookingId);
        if (isset($dto['service_id'])) {
            $reservation->setServiceId((int) $dto['service_id']);
        }
        if (isset($dto['employee_id'])) {
            $reservation->setEmployeeId((int) $dto['employee_id']);
        }
        if (isset($dto['location_id'])) {
            $reservation->setLocationId((int) $dto['location_id']);
        }
        if (isset($dto['capacity'])) {
            $reservation->setCapacity((int) $dto['capacity']);
        }
        // start_utc / end_utc / buffer_* are the columns availability reads.
        $this->applyReservationTimes($reservation, $dto['start_gmt'] ?? null, $dto['end_gmt'] ?? null);
        return $reservation;
    }

    /**
     * Copy the money fields the pricing step sets onto a reservation: price from
     * calculateReservationPrice(); discount, total_price and deposit_amount from
     * PriceCalculator::applyDiscounts().
     */
    private function copyReservationMoney(
        \MinPin\Modules\Appointment\Entities\Reservation $priced,
        \MinPin\Modules\Appointment\Entities\Reservation $target,
    ): void {
        $target->setPrice($priced->getPrice());
        $target->setDiscount($priced->getDiscount());
        $target->setTotalPrice($priced->getTotalPrice());
        $target->setDepositAmount($priced->getDepositAmount());
    }

    /**
     * Set a written reservation's times through ReservationTimes: start from
     * $startGmt; end from $endGmt when it is after the start, otherwise from the service's
     * effective duration for the reservation's employee; buffers from the service; local
     * values in the site timezone. Without a parseable start the raw strings are stored as
     * before — no slot check ran for such a reservation and nothing can be derived from it.
     */
    private function applyReservationTimes(
        \MinPin\Modules\Appointment\Entities\Reservation $reservation,
        mixed $startGmt,
        mixed $endGmt,
    ): void {
        $startUtc = is_scalar($startGmt) ? $this->parseUtcInstant((string) $startGmt) : null;
        if ($startUtc === null) {
            if (is_scalar($startGmt)) {
                $reservation->setStartGmt((string) $startGmt);
            }
            if (is_scalar($endGmt)) {
                $reservation->setEndGmt((string) $endGmt);
            }
            return;
        }

        $service = $reservation->getServiceId() > 0 ? $this->serviceRepo->findById($reservation->getServiceId()) : null;

        $this->reservationTimes->apply(
            $reservation,
            $startUtc,
            is_scalar($endGmt) ? $this->parseUtcInstant((string) $endGmt) : null,
            $service instanceof Service ? $service : null,
        );
    }

    // -----------------------------------------------------------------------
    // Step 13 — Coupon usage increment
    // -----------------------------------------------------------------------

    /**
     * Take one use of the coupon for a booking that holds a place, and give back the use of a coupon
     * the booking no longer has. It is taken when the booking is made, not when it is
     * confirmed: otherwise several unpaid bookings would all keep the discount of the last use.
     * A cancelled or failed booking gives it back in BookingRepository::save(), which every way to
     * cancel goes through, the expiry of unpaid bookings included.
     *
     * The booking remembers the coupon it has counted (coupon_usage_counted_id), so a booking that is
     * confirmed, or goes from confirmed to no-show and back, counts it only once.
     *
     * Runs inside the write transaction; CouponRepository::incrementUsage() takes the coupon
     * row lock and tells when the usage limit is exhausted:
     *  - a visitor's booking, one created directly as confirmed, or another coupon on a confirmed one → WP_Error minpin_coupon_invalid;
     *    the caller returns it from the transaction callback, so nothing is stored;
     *  - any other write of the staff proceeds, the use is counted over the limit and a warning is
     *    logged (spec R6).
     *
     * @param ?\MinPin\Modules\Appointment\Entities\CouponData $coupon
     * @param ?\MinPin\Modules\Appointment\Enums\BookingStatus $oldStatus  null on create
     */
    private function holdCouponUsage(
        Booking $booking,
        ?\MinPin\Modules\Appointment\Entities\CouponData $coupon,
        ?\MinPin\Modules\Appointment\Enums\BookingStatus $oldStatus,
        BookingWriteActor $actor,
        bool $couponChanged = false,
    ): ?WP_Error {
        // A confirmed booking has counted its coupon: only another coupon changes anything.
        if (($oldStatus === BookingStatus::Confirmed && !$couponChanged) || !$booking->getStatus()->isActive()) {
            return null;
        }
        if ($coupon === null && !$couponChanged && ($booking->getCouponUsageCountedId() === null || (int) $booking->getCouponId() > 0)) {
            return null;
        }

        // The "already counted" decision reads the stored value with FOR UPDATE, not the entity:
        // two confirmations that race (a double click) both loaded the booking before either
        // committed, so both snapshots say "not counted". Step 12 has already written this
        // booking — the UPDATE on an update, the INSERT on a create — so this transaction holds
        // the booking row lock: the read waits for nothing new, returns the committed value and
        // adds no lock-order edge (D17: booking row before the coupon row taken below).
        // The stored value wins over a stale snapshot; the entity follows it.
        if ($booking->getId() !== null) {
            $storedCountedId = $this->bookings->lockCouponUsageCountedId($booking->getId());
            if ($storedCountedId !== $booking->getCouponUsageCountedId()) {
                $booking->setCouponUsageCountedId($storedCountedId);
            }
        }

        if ($coupon !== null && $booking->getCouponUsageCountedId() === $coupon->id) {
            return null;
        }
        $this->bookings->giveCouponBack($booking); // of the coupon that was replaced or removed
        if ($coupon === null) {
            return null;
        }

        $isChosenNow = $oldStatus === null || $couponChanged;
        $isRefused = $isChosenNow && ($actor->isPublic() || $booking->getStatus() === BookingStatus::Confirmed);
        if (!$this->coupons->incrementUsage($coupon, evenOverLimit: !$isRefused)) {
            if ($isRefused) {
                return ErrorFactory::couponInvalid(
                    /* translators: %s: coupon code */
                    sprintf(__("Coupon '%s' has reached its usage limit.", 'minpin'), $coupon->code)
                );
            }
            $this->log->log(
                entityType: 'booking',
                entityId: (int) $booking->getId(),
                action: 'coupon_limit_exceeded',
                description: new ActivityNote('coupon_over_limit', ['coupon' => $coupon->code]),
                moduleType: 'appointment',
                actorType: 'system',
            );
        }
        $this->markCouponCounted($booking, $coupon);

        return null;
    }

    /**
     * Store the counted coupon on the booking inside the write transaction. The
     * booking row is already locked by this transaction (step 12's write), so this UPDATE takes
     * no new lock. Whether to count at all is decided by holdCouponUsage() from the
     * stored value read with FOR UPDATE — the entity's snapshot alone cannot see a concurrent
     * confirmation that committed after this transaction read the booking.
     */
    private function markCouponCounted(Booking $booking, \MinPin\Modules\Appointment\Entities\CouponData $coupon): void
    {
        $booking->setCouponUsageCountedId($coupon->id);
        $this->bookings->save($booking, suppressEvents: true);
    }

    // -----------------------------------------------------------------------
    // Step 16 — Event dispatch
    // -----------------------------------------------------------------------

    /**
     * Dispatch domain events AFTER TX commit per spec §5.1.
     *
     * Events emitted:
     *   booking.placed_by_user — on POST with non-draft status
     *   booking.updated        — on PUT (always)
     *   booking.status_changed — on PUT with status delta
     *   booking.completed      — on transition to completed
     *   booking.confirmed      — on transition to confirmed
     *   booking.cancelled      — on transition to cancelled
     *   booking.refunded       — on transition to refunded
     *
     * @param ?\MinPin\Modules\Appointment\Enums\BookingStatus $oldStatus  null on create
     */
    private function dispatchEvents(
        Booking $booking,
        array $payload,
        bool $isNew,
        ?\MinPin\Modules\Appointment\Enums\BookingStatus $oldStatus,
        ?BookingBefore $before = null,
    ): void {
        $payload_obj = (object) [
            'booking'    => $booking,
            'booking_id' => $booking->getId(),
            'uid'        => $booking->getUid(),
            'customer_id'=> $booking->getCustomerId(),
        ];

        $newStatus = $booking->getStatus();

        if ($isNew) {
            // booking.placed_by_user on non-draft creates
            if ($newStatus !== \MinPin\Modules\Appointment\Enums\BookingStatus::Draft) {
                $this->events->dispatch('booking.placed_by_user', $payload_obj);
            }
        } else {
            // booking.updated always on PUT
            $this->events->dispatch('booking.updated', (object) ((array) $payload_obj + ['before' => $before]));

            // Status transition events
            if ($oldStatus !== null && $oldStatus !== $newStatus) {
                $statusPayload = (object) [
                    'booking'    => $booking,
                    'from'       => $oldStatus->value,
                    'to'         => $newStatus->value,
                ];
                $this->events->dispatch('booking.status_changed', $statusPayload);

                // Per-status events
                match ($newStatus) {
                    \MinPin\Modules\Appointment\Enums\BookingStatus::Confirmed  => $this->events->dispatch('booking.confirmed', $payload_obj),
                    \MinPin\Modules\Appointment\Enums\BookingStatus::Completed  => $this->events->dispatch('booking.completed', $payload_obj),
                    \MinPin\Modules\Appointment\Enums\BookingStatus::Cancelled  => $this->events->dispatch('booking.cancelled', (object) ((array) $payload_obj + ['from_status' => $oldStatus->value])),
                    \MinPin\Modules\Appointment\Enums\BookingStatus::Refunded   => $this->events->dispatch('booking.refunded', $payload_obj),
                    default                                                     => null,
                };
            }
        }
    }

    // -----------------------------------------------------------------------
    // Step 17 — Serialize + return
    // -----------------------------------------------------------------------

    /**
     * Build and return the success response, isolating idempotency-store failures
     * so they never convert a committed mutation into a 500 (BLOCKER 4 fix).
     *
     * @param array<string, mixed> $payload
     */
    private function buildSuccessResponseIsolated(
        Booking $booking,
        array $payload,
        BookingWriteActor $actor,
        ?string $idempotencyKey,
        ?string $idempotencyHash,
    ): WP_REST_Response {
        return $this->buildSuccessResponse($booking, $payload, $actor, $idempotencyKey, $idempotencyHash);
    }

    /**
     * Build the success WP_REST_Response for the completed write.
     *
     * Returns 201 on create, 200 on update.
     * Body is a minimal booking shape compatible with BookingsSerializer::toArray().
     * The full field-gated/embedded shape is produced by BookingsController when it
     * re-serializes via BookingsSerializer — this inline shape covers the pipeline-
     * internal response contract.
     *
     * Idempotency store is wrapped in try/catch so a store failure never converts
     * a committed mutation into a 500 response (BLOCKER 4 fix).
     *
     * The public actor changes two things and nothing else: the idempotency cache
     * stores the public shape instead of this admin one, and the returned response data
     * carries the Booking entity under PUBLIC_BOOKING_ENTITY_KEY for PublicBookingsController.
     *
     * @param array<string, mixed> $payload
     * @param BookingWriteActor    $actor   Who wrote this booking.
     */
    private function buildSuccessResponse(
        Booking $booking,
        array $payload,
        BookingWriteActor $actor,
        ?string $idempotencyKey = null,
        ?string $idempotencyHash = null,
    ): WP_REST_Response {
        $isCreate = !(isset($payload['id']) && (int) $payload['id'] > 0);
        $status   = $isCreate ? 201 : 200;

        $body  = $this->serializeBooking($booking);
        $scope = $this->staffScope($actor);
        if ($scope !== null && !$scope->isUnrestricted()) {
            $body = self::withoutProfileId($body);
        }

        // Step 15 — Store idempotency key (after COMMIT, before returning).
        // Isolated: a store failure must not convert a committed mutation into 500.
        // On failure we still return the 2xx payload but attach
        // X-MINPIN-Warning: idempotency-store-failed so clients know the key wasn't persisted
        // (retrying will re-execute the write — the client must handle that risk).
        // Building the cached body lives inside the same try for the same reason.
        $idempotencyStoreFailed = false;
        if ($idempotencyKey !== null && $idempotencyHash !== null) {
            try {
                // Spec D3: the public path caches the PUBLIC shape, never the admin one. An
                // admin-shaped cache entry would replay booking id / customer_id / coupon_id
                // to an anonymous client on the next request with the same Idempotency-Key
                // (F19). The admin path caches exactly what it always did.
                $cachedBody = $actor->isPublic()
                    ? PublicBookingShape::toArray($booking, $booking->getCurrency())
                    : $body;

                $this->idempotency->finalize(
                    $idempotencyKey,
                    $idempotencyHash,
                    $status,
                    (string) json_encode($cachedBody),
                    self::IDEMPOTENCY_TTL,
                );
            } catch (\Throwable $e) {
                // Log failure but continue returning the 2xx response.
                Log::error('MinPin idempotency store error (post-commit): ' . $e->getMessage());
                $idempotencyStoreFailed = true;
            }
        }

        // The public controller needs the created entity to build the public shape.
        // Actor-gated, and attached AFTER the idempotency body was encoded, so neither the
        // admin response nor any cached body is touched by it. PublicBookingsController
        // consumes this response and returns one of its own — this object, entity included,
        // never reaches an HTTP client.
        $responseData = $body;
        if ($actor->isPublic()) {
            $responseData[BookingWritePipelineInterface::PUBLIC_BOOKING_ENTITY_KEY] = $booking;
        }

        $response = new WP_REST_Response($responseData, $status);

        if ($idempotencyStoreFailed) {
            $response->header('X-MINPIN-Warning', 'idempotency-store-failed');
        }

        // Only emit Idempotency-Replayed header when client supplied an Idempotency-Key
        // (SF2 fix: no key → no header).
        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            $response->header('Idempotency-Replayed', 'false');
        }

        return $response;
    }

    /**
     * Inline booking serializer for the pipeline response.
     * Returns the same key set as BookingsSerializer::toArray() in 'view' context
     * without requiring BookingsSerializer (which needs ReservationSerializer + agg).
     *
     * @return array<string, mixed>
     */
    private function serializeBooking(Booking $booking): array
    {
        $reservations = array_map(
            fn (\MinPin\Modules\Appointment\Entities\Reservation $r): array => [
                'id'          => $r->getId(),
                'booking_id'  => $r->getBookingId(),
                'service_id'  => $r->getServiceId(),
                'employee_id' => $r->getEmployeeId(),
                'location_id' => $r->getLocationId(),
                'capacity'    => $r->getCapacity(),
                'start_gmt'   => $r->getStartGmt(),
                'end_gmt'     => $r->getEndGmt(),
            ],
            $booking->getReservations(),
        );

        return [
            'id'               => $booking->getId(),
            'uid'              => $booking->getUid(),
            'status'           => $booking->getStatus()->value,
            'customer_id'      => $booking->getCustomerId(),
            'reservations'     => array_values($reservations),
            'totals'           => [
                'subtotal' => $booking->getSubtotal()->getAmount(),
                'discount' => $booking->getDiscount()->getAmount(),
                'tax'      => $booking->getTax()->getAmount(),
                'total'    => $booking->getTotal()->getAmount(),
            ],
            'currency'         => $booking->getCurrency(),
            'coupon_id'        => $booking->getCouponId(),
            'coupon_code'      => $booking->getCouponCode() !== '' ? $booking->getCouponCode() : null,
            'payment_status'   => 'unpaid',
            'date_created'     => $booking->getCreatedAt(),
            'date_created_gmt' => $booking->getDateCreatedGmt(),
            'date_modified'    => $booking->getUpdatedAt(),
            'date_modified_gmt'=> $booking->getDateModifiedGmt(),
        ];
    }

    // -----------------------------------------------------------------------
    // Step 6 — Customer match / create
    // -----------------------------------------------------------------------

    /**
     * Match or create a Customer from the request payload.
     *
     * Resolution order:
     *  1. customer_id present → load directly (admin direct-link, no match needed).
     *  2. customer.email / customer.phone → run CustomerMatchService::match().
     *  3. Neither → anonymous (walk-in) booking, return null.
     *
     * On REUSE, and on CREATE_CONFLICT by the email: load existing Customer by matched id and
     * optionally update name fields. On CREATE_NEW: build and save a new Customer entity.
     *
     * @param array<string, mixed> $payload
     */
    private function matchOrCreateCustomer(array $payload, BookingWriteActor $actor): ?Customer
    {
        // Path 1 — explicit customer_id.
        if (isset($payload['customer_id']) && (int) $payload['customer_id'] > 0) {
            /** @var Customer|null $c */
            $c = $this->customerRepo->findById((int) $payload['customer_id']);
            return $c; // null is acceptable (admin passed a stale id — booking proceeds anonymous)
        }

        // Path 2 — customer object in payload.
        $customerInput = $payload['customer'] ?? null;
        if (!is_array($customerInput)) {
            // No customer data at all — anonymous/walk-in booking.
            return null;
        }

        // The booking form names the country of the site; without one a number is not guessed to be American.
        $result = $this->customerMatch->match([
            'email'        => $customerInput['email'] ?? null,
            'phone'        => $customerInput['phone'] ?? null,
            'phone_region' => $customerInput['phone_region'] ?? ($actor->isPublic() ? '' : 'US'),
        ]);

        // The email of one customer and the phone of another: both are unique, so no third customer can
        // have them. The email decides, and the booking itself keeps the phone that was typed.
        $matchedId = $result->kind === MatchResult::CREATE_CONFLICT ? $result->emailMatchedId : $result->customerId;
        if ($result->kind !== MatchResult::CREATE_NEW && $matchedId !== null) {
            /** @var Customer|null $existing */
            $existing = $this->customerRepo->findById($matchedId);
            if ($existing !== null) {
                // Spec D3/D5: only an actor allowed to edit profiles merges the request into
                // the matched customer. The public actor just links the booking — knowing an
                // email must not let a visitor rewrite someone's name, phone or notes.
                // A staff writer edits the shared profile only with minpin_manage_customers: an
                // employee's booking keeps its input on the booking snapshot alone. A scoped
                // writer never edits it, whatever caps they hold: the
                // profile is a customer surface, which UnscopedSurfaceGate keeps scoped users off.
                if (
                    $actor->mayUpdateMatchedCustomer()
                    && $this->staffScope($actor)?->isUnrestricted() === true
                    && $this->currentUserCan('minpin_manage_customers')
                ) {
                    $this->mergeCustomerFields($existing, $customerInput);
                    if ($existing->hasChanges()) {
                        $fields = array_fill_keys(array_keys($existing->getChanges()), []);
                        $this->customerRepo->save($existing);
                        $this->logCustomer($existing, 'updated', $actor, $fields);
                    }
                }
                return $existing;
            }
        }

        if ($result->kind === MatchResult::CREATE_NEW) {
            // Anonymous walk-in: email AND phone both absent.
            if ($result->method === 'walk_in') {
                return null;
            }

            $newCustomer = new Customer();
            $this->mergeCustomerFields($newCustomer, $customerInput);
            if ($result->normalizedEmail !== null) {
                $newCustomer->setEmail($result->normalizedEmail);
            }
            if ($result->normalizedPhone !== null) {
                $newCustomer->setPhoneE164($result->normalizedPhone);
            } elseif (trim((string) ($customerInput['phone'] ?? '')) !== '') {
                // Its country is unknown: the number stays as typed.
                $newCustomer->setPhone(trim((string) $customerInput['phone']));
            }
            $newCustomer->setMatchProvenance([
                'method'           => $result->method,
                'email_matched_id' => $result->emailMatchedId,
                'phone_matched_id' => $result->phoneMatchedId,
            ]);
            $this->customerRepo->save($newCustomer);
            $this->logCustomer($newCustomer, 'created', $actor);
            return $newCustomer;
        }

        return null;
    }

    /** @param array<string, array{}> $fields names of the changed fields */
    private function logCustomer(Customer $customer, string $action, BookingWriteActor $actor, array $fields = []): void
    {
        $this->log->log(
            entityType: 'customer',
            entityId: (int) $customer->getId(),
            action: $action,
            description: sprintf('Customer %s with a booking', $action),
            moduleType: AuditFields::MODULE,
            actorType: $actor->activityActorType(),
            diff: $fields,
        );
    }

    /**
     * Copy first_name / last_name / phone / notes from input array onto entity.
     *
     * @param array<string, mixed> $input
     */
    private function mergeCustomerFields(Customer $customer, array $input): void
    {
        if (isset($input['first_name'])) {
            $customer->setFirstName((string) $input['first_name']);
        } elseif (isset($input['name']) && !isset($input['last_name'])) {
            // Public form sends a single 'name' field: split on the first space.
            $parts = explode(' ', trim((string) $input['name']), 2);
            $customer->setFirstName($parts[0]);
            $customer->setLastName($parts[1] ?? '');
            $input['last_name'] = $parts[1] ?? ''; // avoid re-splitting below
        }
        if (isset($input['last_name'])) {
            $customer->setLastName((string) $input['last_name']);
        }
        if (isset($input['phone']) && !isset($input['email'])) {
            // Phone-only contact: store raw phone (E164 normalisation done by matcher).
            $customer->setPhone((string) $input['phone']);
        }
        if (isset($input['notes'])) {
            $customer->setNotes((string) $input['notes']);
        }
    }

    /**
     * Copy the customer data entered in this request onto the booking row:
     * customer_name / customer_email / customer_phone keep what was booked even if the
     * profile changes later, and a walk-in booking without a profile still has contacts.
     *
     * Name = "first_name last_name" (admin form), falling back to "name" (public form).
     * Values are trimmed; an empty value never overwrites the stored snapshot.
     *
     * Spec F45: afterwards every snapshot field that is still empty is filled from $customer
     * — an admin booking that sends only customer_id gets the profile's name, email and
     * phone. The phone is the raw phone, else phone_e164: a customer created with an email
     * keeps phone empty and only phone_e164 (mergeCustomerFields()). The caller passes null
     * for the public actor.
     *
     * @param array<string, mixed> $payload
     */
    private function applyCustomerSnapshot(Booking $booking, array $payload, ?Customer $customer = null): void
    {
        $input = $payload['customer'] ?? null;
        if (is_array($input)) {
            $name = trim(trim((string) ($input['first_name'] ?? '')) . ' ' . trim((string) ($input['last_name'] ?? '')));
            if ($name === '') {
                $name = trim((string) ($input['name'] ?? ''));
            }
            if ($name !== '') {
                $booking->setCustomerName($name);
            }

            $email = trim((string) ($input['email'] ?? ''));
            if ($email !== '') {
                $booking->setCustomerEmail($email);
            }

            $phone = trim((string) ($input['phone'] ?? ''));
            if ($phone !== '') {
                $booking->setCustomerPhone($phone);
            }
        }

        if ($customer === null) {
            return;
        }

        $profileName = $customer->getDisplayName();
        if ($booking->getCustomerName() === '' && $profileName !== '') {
            $booking->setCustomerName($profileName);
        }

        $profileEmail = trim((string) $customer->getEmail());
        if ($booking->getCustomerEmail() === '' && $profileEmail !== '') {
            $booking->setCustomerEmail($profileEmail);
        }

        $profilePhone = trim((string) $customer->getPhone());
        if ($profilePhone === '') {
            $profilePhone = trim((string) $customer->getPhoneE164());
        }
        if ($booking->getCustomerPhone() === '' && $profilePhone !== '') {
            $booking->setCustomerPhone($profilePhone);
        }
    }

    // -----------------------------------------------------------------------
    // Step 7 — Load or new Booking
    // -----------------------------------------------------------------------

    /**
     * If the payload carries an 'id', load the existing booking (404 on missing).
     * Otherwise create a new Booking entity and assign a uid.
     *
     * @param array<string, mixed> $payload
     * @return Booking|WP_Error
     */
    private function loadOrNewBooking(array $payload): Booking|WP_Error
    {
        if (isset($payload['id']) && (int) $payload['id'] > 0) {
            // Fresh, not the identity-map instance: this runs under the employee locks and
            // must see writes committed since the pre-lock read.
            $booking = $this->bookings->findByIdFresh((int) $payload['id']);
            if ($booking === null) {
                return ErrorFactory::bookingNotFound();
            }
            return $booking;
        }

        // New booking — 32 lowercase hex chars, 128 bits. The public
        // routes accept exactly [a-f0-9]{32}, so every API booking is reachable by its uid.
        $booking = new Booking();
        $booking->setUid(bin2hex(random_bytes(16)));
        return $booking;
    }

    // -----------------------------------------------------------------------
    // Step 8 — Coupon resolution + lock check
    // -----------------------------------------------------------------------

    /**
     * Resolve coupon from payload and enforce lock rules.
     *
     * Returns the CouponData on success, WP_Error on lock/invalid, or null if
     * no coupon is requested.
     *
     * An update that sends neither `coupon_code` nor `coupon_id` keeps the booking's coupon
     *: a status change from the bookings list sends only `status`, and a first
     * confirmation must still count the coupon. A kept coupon that no longer exists resolves
     * to null without failing the write.
     *
     * @param array<string, mixed>  $payload
     * @param Booking               $booking  Current booking state (may be new).
     * @return \MinPin\Modules\Appointment\Entities\CouponData|WP_Error|null
     */
    private function resolveCoupon(
        array $payload,
        Booking $booking,
    ): \MinPin\Modules\Appointment\Entities\CouponData|WP_Error|null {
        $couponCode = $payload['coupon_code'] ?? null;
        $couponId   = isset($payload['coupon_id']) ? (int) $payload['coupon_id'] : null;

        // Determine new coupon id (null = remove coupon).
        $newCoupon = null;
        if (!$booking->isNew() && !array_key_exists('coupon_code', $payload) && !array_key_exists('coupon_id', $payload)) {
            $keptCouponId = (int) ($booking->getCouponId() ?? 0);
            if ($keptCouponId <= 0) {
                return null;
            }
            $newCoupon = $this->coupons->findById($keptCouponId);
            if ($newCoupon === null) {
                return null;
            }
        } elseif ($couponCode !== null && $couponCode !== '') {
            $newCoupon = $this->coupons->findByCode((string) $couponCode);
            if ($newCoupon === null) {
                /* translators: %s: coupon code */
                return ErrorFactory::couponInvalid(sprintf(__("Coupon code '%s' not found.", 'minpin'), $couponCode));
            }
        } elseif ($couponId !== null && $couponId > 0) {
            $newCoupon = $this->coupons->findById($couponId);
            if ($newCoupon === null) {
                return ErrorFactory::couponInvalid(__('Coupon not found.', 'minpin'));
            }
        }

        // Enforce lock: existing booking in committed status cannot change coupon.
        if (!$booking->isNew()) {
            try {
                $this->couponLocker->ensureCouponMutable(
                    $booking->getStatus(),
                    $booking->getCouponId(),
                    $newCoupon?->id,
                );
            } catch (\MinPin\Modules\Appointment\Exceptions\CouponLockedException $e) {
                return ErrorFactory::couponLocked($e->getBookingStatus());
            }
        }

        return $newCoupon;
    }

    // -----------------------------------------------------------------------
    // Step 9 — Reservation diff validation
    // -----------------------------------------------------------------------

    /**
     * Step 9 — validate the reservation diff. Runs inside the write transaction and under
     * the employee locks, so no concurrent write for the same employee can take
     * the capacity between this check and COMMIT.
     *
     * 0. Reservation fields (validateReservationFields()): a parseable effective start and a
     *    capacity of at least 1 for every created or updated reservation — 400 rest_invalid_param.
     *    The number of people must be within the limits of the service — 400 minpin_people_out_of_range.
     * 1. DST pre-check (when a DstValidator is injected).
     * 2. Structural validation: each toCreate DTO must have service_id + employee_id.
     * 3. Slot check through SlotMatcher by the start INSTANT, with employee and location
     *    from the request, in the actor's mode: admin → WorkingPeriod (fits a
     *    working period with free capacity, no grid, no booking-window rules); public →
     *    OfferedSlot (must equal a slot that GET /availability offers).
     *    - Each candidate carries the end its row will block (ReservationTimes); WorkingPeriod
     *      checks the window up to max(that end, start + duration).
     *    - On update the booking's own stored reservations are excluded (booking_not_in).
     *    - This booking's unchanged reservations, and every reservation that passed its
     *      check earlier in this request, are passed as pending with actual capacity.
     *    - All failures are collected before returning.
     *    - Each error's reservation_index is the reservation's 0-based position in the request's
     *      `reservations` (the diff's keys); for an update without `reservations`, its position in
     *      Booking::getReservations(). Errors about a stored reservation add reservation_id (F44).
     * 4. Breaks: WorkingPeriod refuses a window that overlaps an employee break
     *    unless breaksAllowed(). When every refused reservation falls into a break, the answer is
     *    minpin_reservation_in_break (each error names the break; can_override tells whether a
     *    confirmation would help); any other mix is minpin_reservation_unavailable, each error with
     *    its reason (slot_conflict | outside_hours | schedule_break).
     * 5. Staff writes: an employee who does not do the service is minpin_employee_not_for_service
     *    (reason employee_not_for_service). A visitor's slot check already refuses such a pair.
     *
     * Every WP_Error returned here leaves the transaction callback, so the runner rolls back
     * and runTransaction() releases the idempotency claim once.
     *
     * @param array<string, mixed> $payload
     * @return WP_Error|list<array{reservation_index: int, break: \MinPin\Modules\Appointment\Schedule\BreakInterval}>
     *         the refusal, or the reservations accepted over an allowed break (for logBreakOverrides())
     */
    private function validateReservationDiff(
        ReservationDiff $diff,
        Booking $booking,
        array $payload,
        BookingWriteActor $actor,
    ): WP_Error|array {
        $fieldsError = $this->validateReservationFields($diff);
        if ($fieldsError !== null) {
            return $fieldsError;
        }

        // bookingIdToExclude: when updating, exclude the booking's own reservations
        // from the blocking set so they don't block their own new slots.
        $bookingIdToExclude = $booking->isNew() ? null : $booking->getId();

        /** @var list<array<string, mixed>> $availabilityErrors entries built by availabilityError() */
        $availabilityErrors = [];

        // Spec §17.3 (D18): whether an employee break counts as working time for this write.
        $allowBreaks = $this->breaksAllowed($payload, $actor);
        // Owner decision D18 (public-booking-write spec §17.3): a scoped user books over a break only
        // on their own reservations. Decided per row, for created, updated and revived kept rows alike.
        $allowBreaksFor = fn (int $employeeId): bool => $allowBreaks && $this->ownsBreakOverride($actor, $employeeId);
        /** @var list<array{reservation_index: int, break: \MinPin\Modules\Appointment\Schedule\BreakInterval}> $breakOverrides */
        $breakOverrides = [];

        // Pre-check: DST validation — run before availability / structural checks so the
        // error message is actionable (DST ambiguity trumps availability conflicts).
        // Uses site timezone (wp_timezone_string()) as the reference for local time.
        if ($this->dstValidator !== null) {
            $siteTz = function_exists('wp_timezone_string') ? wp_timezone_string() : 'UTC';
            $allDtos = array_merge(
                $diff->toCreate,
                array_map(fn (array $pair) => $pair['incoming'], $diff->toUpdate),
            );
            foreach ($allDtos as $dto) {
                $startGmt = (string) ($dto['start_gmt'] ?? '');
                if ($startGmt === '') {
                    continue;
                }
                $dstError = $this->dstValidator->validate($startGmt, $siteTz);
                if ($dstError !== null) {
                    return $dstError;
                }
            }
        }

        $services = $this->servicesForDiff($diff);

        $peopleError = $this->validatePeople($diff, $services);
        if ($peopleError !== null) {
            return $peopleError;
        }

        // Capacity this booking keeps: its stored rows are excluded by booking_not_in.
        // A write that revives the booking (non-blocking → blocking status, the planner's rule)
        // makes these reservations occupy capacity again, so each is re-checked first, in the
        // actor's mode, with the reservations already accepted as pending.
        $revives = !$booking->isNew() && $this->lockPlanner->movesIntoBlockingStatus($payload, $booking);
        /** @var Reservation[] $pending */
        $pending = [];
        foreach ($diff->unchanged as $keptIndex => $kept) {
            $keptStart = $this->parseUtcInstant((string) ($kept->getStartGmt() ?? ''));
            if ($keptStart === null) {
                continue;
            }
            $keptCandidate = [
                'service_id'  => $kept->getServiceId(),
                'employee_id' => $kept->getEmployeeId(),
                'location_id' => $kept->getLocationId(),
                'start_utc'   => $keptStart,
                'capacity'    => $kept->getCapacity(),
            ];
            // Every candidate carries the end its row blocks (ReservationTimes): WorkingPeriod
            // checks the window up to it, not only start + duration.
            $keptPending = $this->pendingReservation(
                $keptCandidate,
                (string) ($kept->getEndGmt() ?? ''),
                $services[$kept->getServiceId()] ?? null,
            );
            $keptCandidate['end_utc'] = $keptPending->getEnd()->getUtc();

            if ($revives) {
                $keptCheck = $this->slots->check($actor->slotCheckMode(), $keptCandidate, $bookingIdToExclude, $pending, $allowBreaksFor((int) $keptCandidate['employee_id']));
                if (!$keptCheck->available) {
                    $availabilityErrors[] = $this->availabilityError($keptIndex, $keptCandidate, (string) $kept->getStartGmt(), $keptCheck, $kept->getId());
                    continue;
                }
                if ($keptCheck->overrodeBreak()) {
                    $breakOverrides[] = ['reservation_index' => $keptIndex, 'break' => $keptCheck->break];
                }
            }

            $pending[] = $keptPending;
        }

        // Structural validation + slot check for toCreate DTOs
        foreach ($diff->toCreate as $index => $dto) {
            if (empty($dto['service_id']) || empty($dto['employee_id'])) {
                return new WP_Error(
                    'minpin_reservation_invalid',
                    'Each reservation must include service_id and employee_id.',
                    ['status' => 400]
                );
            }

            $startGmt = (string) ($dto['start_gmt'] ?? '');
            // validateReservationFields() admits only parseable starts: no reservation skips the check.
            $startUtc = $this->parseUtcInstant($startGmt)
                ?? throw new \LogicException('A reservation start reached the slot check unvalidated.');

            $candidate = [
                'service_id'  => (int) $dto['service_id'],
                'employee_id' => (int) $dto['employee_id'],
                'location_id' => isset($dto['location_id']) ? (int) $dto['location_id'] : null,
                'start_utc'   => $startUtc,
                'capacity'    => (int) ($dto['capacity'] ?? 1),
            ];
            $createdPending = $this->pendingReservation(
                $candidate,
                (string) ($dto['end_gmt'] ?? ''),
                $services[$candidate['service_id']] ?? null,
            );
            $candidate['end_utc'] = $createdPending->getEnd()->getUtc();

            if (!$actor->isPublic() && $this->employeeLacksService($candidate, $services, $diff)) {
                $availabilityErrors[] = $this->employeeError($index, $candidate, $startGmt);
                continue;
            }

            $createCheck = $this->slots->check($actor->slotCheckMode(), $candidate, $bookingIdToExclude, $pending, $allowBreaksFor($candidate['employee_id']));
            if ($createCheck->available) {
                $pending[] = $createdPending;
                if ($createCheck->overrodeBreak()) {
                    $breakOverrides[] = ['reservation_index' => $index, 'break' => $createCheck->break];
                }
            } else {
                $availabilityErrors[] = $this->availabilityError($index, $candidate, $startGmt, $createCheck);
            }
        }

        // Slot check for toUpdate pairs: missing fields fall back to the stored reservation.
        foreach ($diff->toUpdate as $pairIndex => $pair) {
            $incoming = $pair['incoming'];
            $existing = $pair['existing'];

            $startGmt = (string) ($incoming['start_gmt'] ?? ($existing->getStartGmt() ?? ''));
            // validateReservationFields() admits only parseable effective starts.
            $startUtc = $this->parseUtcInstant($startGmt)
                ?? throw new \LogicException('A reservation start reached the slot check unvalidated.');

            $candidate = [
                'service_id'  => (int) ($incoming['service_id'] ?? $existing->getServiceId()),
                'employee_id' => (int) ($incoming['employee_id'] ?? $existing->getEmployeeId()),
                'location_id' => array_key_exists('location_id', $incoming)
                    ? ($incoming['location_id'] !== null ? (int) $incoming['location_id'] : null)
                    : $existing->getLocationId(),
                'start_utc'   => $startUtc,
                'capacity'    => (int) ($incoming['capacity'] ?? $existing->getCapacity()),
            ];
            // A moved start without a new end: derive the end from the service duration.
            $endGmt = (string) ($incoming['end_gmt'] ?? (isset($incoming['start_gmt']) ? '' : ($existing->getEndGmt() ?? '')));
            $updatedPending = $this->pendingReservation($candidate, $endGmt, $services[$candidate['service_id']] ?? null);
            $candidate['end_utc'] = $updatedPending->getEnd()->getUtc();

            if (!$actor->isPublic() && $this->employeeLacksService($candidate, $services, $diff)) {
                $availabilityErrors[] = $this->employeeError($pairIndex, $candidate, $startGmt, $existing->getId());
                continue;
            }

            $updateCheck = $this->slots->check($actor->slotCheckMode(), $candidate, $bookingIdToExclude, $pending, $allowBreaksFor($candidate['employee_id']));
            if ($updateCheck->available) {
                $pending[] = $updatedPending;
                if ($updateCheck->overrodeBreak()) {
                    $breakOverrides[] = ['reservation_index' => $pairIndex, 'break' => $updateCheck->break];
                }
            } else {
                $availabilityErrors[] = $this->availabilityError($pairIndex, $candidate, $startGmt, $updateCheck, $existing->getId());
            }
        }

        // Aggregated errors — every refused reservation in one response.
        if ($availabilityErrors !== []) {
            return $this->reservationsRefused($availabilityErrors, $actor);
        }

        return $breakOverrides;
    }

    /**
     * Spec §17.3 (D18): an employee break counts as working time for this write only when the
     * admin actor sends `confirm_break_overlap: true` (a JSON boolean — "true" or 1 do not count)
     * and the current user holds minpin_book_during_breaks. Without the capability the key has no
     * effect. The public actor cannot send the key at all (forbiddenKeysGate()).
     *
     * @param array<string, mixed> $payload
     */
    private function breaksAllowed(array $payload, BookingWriteActor $actor): bool
    {
        return !$actor->isPublic()
            && ($payload['confirm_break_overlap'] ?? false) === true
            && $this->currentUserCan(self::BOOK_DURING_BREAKS_CAP);
    }

    /**
     * Decision 7: whether this writer's break override can reach a reservation of $employeeId.
     * Unscoped and unrestricted writers reach every row; a scoped writer only their own.
     */
    private function ownsBreakOverride(BookingWriteActor $actor, int $employeeId): bool
    {
        $scope = $this->staffScope($actor);

        return $scope === null || $scope->isUnrestricted() || $employeeId === $scope->linkedEmployeeId();
    }

    /** Only an unscoped or unrestricted staff writer gets blank snapshot fields from the matched profile. */
    private function profileFillsSnapshot(BookingWriteActor $actor): bool
    {
        if ($actor->isPublic()) {
            return false;
        }
        $scope = $this->staffScope($actor);

        return $scope === null || $scope->isUnrestricted();
    }

    /**
     * A booking whose snapshot name is blank shows the linked
     * profile's name on read (BookingsController::fillCustomersFromProfiles). So a scoped writer
     * who sends a contact value must also send the name: otherwise typing someone's email or
     * phone would return the name of the customer it matched, anywhere on the site.
     *
     * @param array<string, mixed> $payload
     */
    private function scopedCustomerNameError(array $payload, Booking $booking): ?WP_Error
    {
        $input = $payload['customer'] ?? null;
        if (!is_array($input)) {
            return null;
        }
        $email = trim((string) ($input['email'] ?? ''));
        $phone = trim((string) ($input['phone'] ?? ''));
        if ($email === '' && $phone === '') {
            return null; // no contact → no match → nothing to reveal
        }

        $name = trim(trim((string) ($input['first_name'] ?? '')) . ' ' . trim((string) ($input['last_name'] ?? '')));
        if ($name === '') {
            $name = trim((string) ($input['name'] ?? ''));
        }
        if ($name !== '' || ($booking->isNew() ? '' : $booking->getCustomerName()) !== '') {
            return null;
        }

        return ErrorFactory::custom(
            'minpin_customer_name_required',
            __('Enter the customer name together with their email or phone.', 'minpin'),
            422,
            ['field' => 'customer.first_name'],
        );
    }

    /**
     * Capability spec D3/D5 for a scoped writer. Returns a 403 WP_Error or null.
     *
     * @param array<string, mixed> $payload
     */
    private function scopeGate(BookingScope $scope, ReservationDiff $diff, array $payload, bool $changesStatus): ?WP_Error
    {
        // Decision 6: a scoped writer lacks minpin_manage_customers; matching by email/phone still works.
        if (array_key_exists('customer_id', $payload)) {
            return ErrorFactory::custom('minpin_scope_forbidden_key', 'customer_id cannot be sent by a scoped user.', 403);
        }

        $before = [];
        $after  = [];
        foreach ($diff->toCreate as $dto) {
            $after[] = [(int) ($dto['employee_id'] ?? 0), isset($dto['location_id']) ? (int) $dto['location_id'] : null];
        }
        foreach ($diff->toUpdate as $pair) {
            $existing = $pair['existing'];
            $incoming = $pair['incoming'];
            $before[] = [$existing->getEmployeeId(), $existing->getLocationId()];
            $after[]  = [
                isset($incoming['employee_id']) ? (int) $incoming['employee_id'] : $existing->getEmployeeId(),
                array_key_exists('location_id', $incoming)
                    ? ($incoming['location_id'] === null ? null : (int) $incoming['location_id'])
                    : $existing->getLocationId(),
            ];
        }
        foreach ($diff->toDelete as $deleted) {
            $before[] = [$deleted->getEmployeeId(), $deleted->getLocationId()];
        }
        // Decision 5 (review finding 3): a status change — cancel, confirm, revive — changes every
        // reservation of the booking, so the rows the diff leaves `unchanged` are touched too.
        if ($changesStatus) {
            foreach ($diff->unchanged as $kept) {
                $before[] = [$kept->getEmployeeId(), $kept->getLocationId()];
            }
        }

        foreach (array_merge($before, $after) as [$employeeId, $locationId]) {
            if (!$scope->allowsReservation($employeeId, $locationId)) {
                return ErrorFactory::custom('minpin_reservation_out_of_scope', __('This reservation is outside your scope.', 'minpin'), 403);
            }
        }

        // The booking must stay visible: a scoped user cannot hand it away or create it invisible.
        $remaining = $after;
        foreach ($diff->unchanged as $kept) {
            $remaining[] = [$kept->getEmployeeId(), $kept->getLocationId()];
        }
        foreach ($remaining as [$employeeId, $locationId]) {
            if ($scope->allowsReservation($employeeId, $locationId)) {
                return null;
            }
        }

        return ErrorFactory::custom('minpin_reservation_out_of_scope', __('The booking would leave your scope.', 'minpin'), 403);
    }

    /** @param array<string, mixed> $payload */
    private function changesStatus(array $payload, Booking $booking): bool
    {
        return !$booking->isNew()
            && array_key_exists('status', $payload)
            && (string) $payload['status'] !== $booking->getStatus()->value;
    }

    /**
     * One data.errors entry for a reservation the slot check refused (spec F44, §17.3 D18).
     * The reason is schedule_break, with the break's type and local times, when the break alone
     * refused it; otherwise slot_conflict.
     *
     * @param int                                    $index         position in the request's `reservations` (validateReservationDiff())
     * @param array{service_id:int, employee_id:int} $candidate
     * @param ?int                                   $reservationId the stored reservation the entry is about; null for a new one
     * @return array<string, mixed>
     */
    private function availabilityError(
        int $index,
        array $candidate,
        string $startGmt,
        SlotCheckResult $check,
        ?int $reservationId = null,
    ): array {
        $error = ['reservation_index' => $index];
        if ($reservationId !== null) {
            $error['reservation_id'] = $reservationId;
        }
        $error += [
            'service_id'  => $candidate['service_id'],
            'employee_id' => $candidate['employee_id'],
            'start_gmt'   => $startGmt,
            'reason'      => $check->isOutsideHours ? 'outside_hours' : 'slot_conflict',
        ];

        if ($check->blockedByBreak() && $check->break !== null) {
            $error['reason'] = 'schedule_break';
            $error['break']  = [
                'type'  => $check->break->type->value,
                'start' => $check->break->startLabel(),
                'end'   => $check->break->endLabel(),
            ];
        }

        return $error;
    }

    /**
     * A visit the booking already had may be moved even after its employee stopped doing the service;
     * sent without an id, it arrives as a deleted and a created one. An unknown service is left to the
     * slot check, which refuses it.
     *
     * @param array{service_id:int, employee_id:int} $candidate
     * @param array<int, Service> $services
     */
    private function employeeLacksService(array $candidate, array $services, ReservationDiff $diff): bool
    {
        $service = $services[$candidate['service_id']] ?? null;
        if ($service === null || $service->hasVariationForEmployee($candidate['employee_id'])) {
            return false;
        }
        foreach ([...array_column($diff->toUpdate, 'existing'), ...$diff->toDelete] as $had) {
            if ($had->getServiceId() === $candidate['service_id'] && $had->getEmployeeId() === $candidate['employee_id']) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array{service_id:int, employee_id:int} $candidate
     * @return array<string, mixed>
     */
    private function employeeError(int $index, array $candidate, string $startGmt, ?int $reservationId = null): array
    {
        return array_replace(
            $this->availabilityError($index, $candidate, $startGmt, new SlotCheckResult(false), $reservationId),
            ['reason' => 'employee_not_for_service'],
        );
    }

    /**
     * The 400 for refused reservations: minpin_reservation_in_break when every
     * refusal is a break — with can_override, whether the current user could confirm it — and
     * minpin_reservation_unavailable otherwise.
     *
     * @param list<array<string, mixed>> $errors entries built by availabilityError()
     */
    private function reservationsRefused(array $errors, BookingWriteActor $actor): WP_Error
    {
        if (in_array('employee_not_for_service', array_column($errors, 'reason'), true)) {
            return new WP_Error(
                'minpin_employee_not_for_service',
                __('The chosen employee does not do this service. Choose another employee or service.', 'minpin'),
                ['status' => 400, 'errors' => $errors],
            );
        }

        $notBreaks = array_filter($errors, static fn (array $error): bool => $error['reason'] !== 'schedule_break');

        if ($notBreaks === []) {
            return new WP_Error(
                'minpin_reservation_in_break',
                sprintf('%d requested slot(s) fall into an employee break.', count($errors)),
                [
                    'status'       => 400,
                    'errors'       => $errors,
                    // Per row (decision 7): a colleague's row never invites a confirmation that cannot help.
                    'can_override' => !$actor->isPublic()
                        && $this->currentUserCan(self::BOOK_DURING_BREAKS_CAP)
                        && array_filter(
                            $errors,
                            fn (array $error): bool => !$this->ownsBreakOverride($actor, (int) $error['employee_id']),
                        ) === [],
                ],
            );
        }

        return new WP_Error(
            'minpin_reservation_unavailable',
            sprintf('%d requested slot(s) are not available.', count($errors)),
            ['status' => 400, 'errors' => $errors],
        );
    }

    /**
     * Step 13b — one schedule_break_override activity entry per reservation booked over an
     * allowed break. Runs inside the write transaction, after every other write.
     *
     * @param list<array{reservation_index: int, break: \MinPin\Modules\Appointment\Schedule\BreakInterval}> $overrides
     */
    private function logBreakOverrides(Booking $booking, array $overrides, BookingWriteActor $actor): void
    {
        $bookingId = $booking->getId();
        if ($bookingId === null) {
            return;
        }

        foreach ($overrides as $override) {
            $break = $override['break'];
            $this->log->log(
                entityType: 'booking',
                entityId: $bookingId,
                action: 'schedule_break_override',
                description: new ActivityNote(
                    $break->type === ScheduleType::Lunch ? 'booked_over_lunch' : 'booked_over_break',
                    ['start' => $break->startLabel(), 'end' => $break->endLabel()],
                ),
                newValues: [
                    'reservation_index' => $override['reservation_index'],
                    'break'             => [
                        'type'  => $break->type->value,
                        'start' => $break->startLabel(),
                        'end'   => $break->endLabel(),
                    ],
                ],
                moduleType: 'appointment',
                actorType: $actor->activityActorType(),
            );
        }
    }

    /**
     * Services referenced by the diff, keyed by id. Used for the duration and buffers of
     * pending reservations; an unknown service leaves them at the DTO's own times.
     *
     * @return array<int, Service>
     */
    private function servicesForDiff(ReservationDiff $diff): array
    {
        $ids = [];
        foreach ($diff->toCreate as $dto) {
            $ids[] = (int) ($dto['service_id'] ?? 0);
        }
        foreach ($diff->toUpdate as $pair) {
            $ids[] = (int) ($pair['incoming']['service_id'] ?? $pair['existing']->getServiceId());
        }
        foreach ($diff->unchanged as $kept) {
            $ids[] = $kept->getServiceId();
        }

        $ids = array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }

        $services = [];
        foreach ($this->serviceRepo->findByIds($ids) as $service) {
            if ($service instanceof Service && $service->getId() !== null) {
                $services[$service->getId()] = $service;
            }
        }

        return $services;
    }

    /**
     * A not-yet-written reservation for the capacity calculation. Every field that
     * AvailabilityCalculator::calculateFreeCapacity() reads is set; start, end and the
     * buffered window are built from the instant, never left at the entity's "now" default.
     *
     * @param array{service_id:int, employee_id:int, location_id:?int, start_utc:\DateTimeImmutable, capacity:int} $candidate
     */
    private function pendingReservation(array $candidate, string $endGmt, ?Service $service): Reservation
    {
        $reservation = new Reservation();
        $reservation->setServiceId($candidate['service_id']);
        $reservation->setEmployeeId($candidate['employee_id']);
        $reservation->setLocationId($candidate['location_id']);
        $reservation->setCapacity($candidate['capacity']);
        // Same computation as a written reservation (applyReservationTimes), so the pending
        // reservation blocks exactly the window its stored row will block.
        $this->reservationTimes->apply($reservation, $candidate['start_utc'], $this->parseUtcInstant($endGmt), $service);

        return $reservation;
    }

    /** A *_gmt value ('Y-m-d H:i:s' or ISO 8601 with Z) as a UTC instant; null when empty or unparseable. */
    private function parseUtcInstant(string $gmt): ?\DateTimeImmutable
    {
        if ($gmt === '') {
            return null;
        }

        try {
            return (new \DateTimeImmutable($gmt, new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('UTC'));
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Fields the slot check relies on, for every reservation this write creates or updates
     *. Checked before anything else in step 9, so no reservation reaches
     * the slot check — or a write — without them:
     *  - start: the DTO's start_gmt, or for an updated reservation without one its stored start,
     *    must parse as a UTC instant;
     *  - capacity: when sent (non-null), an integer of at least 1 — 0 would pass every capacity
     *    comparison and a negative value would free seats in the capacity calculation.
     * A missing capacity keeps the default. Indexes follow the availability errors: the
     * reservation's position in the request (the diff's keys). Created reservations are checked
     * first, then updated ones.
     */
    private function validateReservationFields(ReservationDiff $diff): ?WP_Error
    {
        $entries = [];
        foreach ($diff->toCreate as $index => $dto) {
            // A DTO without service_id / employee_id is answered minpin_reservation_invalid by the
            // structural check, before its start is read; keep that error first.
            $entries[$index] = is_array($dto) && !empty($dto['service_id']) && !empty($dto['employee_id']) ? [$dto, null] : [null, null];
        }
        foreach ($diff->toUpdate as $index => $pair) {
            $entries[$index] = [$pair['incoming'], $pair['existing']];
        }

        foreach ($entries as $index => [$dto, $existing]) {
            if (!is_array($dto)) {
                continue; // not a reservation object: the structural check answers minpin_reservation_invalid
            }

            $start = $dto['start_gmt'] ?? $existing?->getStartGmt();
            if (!is_scalar($start) || $this->parseUtcInstant((string) $start) === null) {
                return $this->invalidReservationField($index, 'start_gmt', 'is required and must be a UTC date-time');
            }

            $capacity = $dto['capacity'] ?? null;
            if ($capacity !== null && (is_bool($capacity) || filter_var($capacity, FILTER_VALIDATE_INT) === false || (int) $capacity < 1)) {
                return $this->invalidReservationField($index, 'capacity', 'must be an integer of at least 1');
            }
        }

        return null;
    }

    /**
     * The number of people must be one the service takes with this employee. A stored visit is asked
     * again only when what the rule depends on changes: the owner may have changed the limits since.
     *
     * @param array<int, Service> $services
     */
    private function validatePeople(ReservationDiff $diff, array $services): ?WP_Error
    {
        $visits = [];
        foreach ($diff->toCreate as $index => $dto) {
            $visits[$index] = [(int) ($dto['service_id'] ?? 0), (int) ($dto['employee_id'] ?? 0), (int) ($dto['capacity'] ?? 1)];
        }
        foreach ($diff->toUpdate as $index => ['incoming' => $dto, 'existing' => $existing]) {
            $stored = [$existing->getServiceId(), $existing->getEmployeeId(), $existing->getCapacity()];
            $visit  = [
                (int) ($dto['service_id'] ?? $stored[0]),
                (int) ($dto['employee_id'] ?? $stored[1]),
                (int) ($dto['capacity'] ?? $stored[2]),
            ];
            if ($visit !== $stored) {
                $visits[$index] = $visit;
            }
        }

        foreach ($visits as $index => [$serviceId, $employeeId, $people]) {
            $service = $services[$serviceId] ?? null;
            if ($service === null) {
                continue; // the slot check refuses an unknown service
            }
            $min = $service->getEffectiveMinCapacity($employeeId);
            $max = $service->getEffectiveMaxCapacity($employeeId);
            if ($people >= $min && $people <= $max) {
                continue;
            }
            $message = match (true) {
                /* translators: %1$s: service */
                $max <= 1     => __('“%1$s” is for one person at a time.', 'minpin'),
                /* translators: %1$s: service, %2$d: number of people */
                $min === $max => __('“%1$s” is for exactly %2$d people.', 'minpin'),
                /* translators: %1$s: service, %2$d: fewest people, %3$d: most people */
                default       => __('“%1$s” is for %2$d to %3$d people.', 'minpin'),
            };

            return new WP_Error(
                'minpin_people_out_of_range',
                sprintf($message, $service->getTitle(), $min, $max),
                ['status' => 400, 'reservation_index' => $index, 'min' => $min, 'max' => $max],
            );
        }

        return null;
    }

    private function invalidReservationField(int $index, string $field, string $problem): WP_Error
    {
        return new WP_Error(
            'rest_invalid_param',
            sprintf('reservations[%d].%s %s.', $index, $field, $problem),
            ['status' => 400, 'params' => ['reservations'], 'reservation_index' => $index, 'field' => $field],
        );
    }

    /**
     * The payload without the reservations' end_gmt when the actor books offered slots:
     * the public form sends a slot the server offered, and the server owns its end. Written and
     * pending reservations then both get start + effective duration from ReservationTimes. The
     * WorkingPeriod (admin) actor keeps its end_gmt.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function withoutPayloadEnds(array $payload, BookingWriteActor $actor): array
    {
        if ($actor->slotCheckMode() !== SlotCheckMode::OfferedSlot || !is_array($payload['reservations'] ?? null)) {
            return $payload;
        }

        foreach ($payload['reservations'] as $i => $dto) {
            if (is_array($dto)) {
                unset($payload['reservations'][$i]['end_gmt']);
            }
        }

        return $payload;
    }

    // -----------------------------------------------------------------------
    // Step 10 — Price recompute
    // -----------------------------------------------------------------------

    /**
     * Recompute booking totals using PriceCalculator::applyDiscounts().
     *
     * Builds the post-diff reservation list (the actual final state that will be saved):
     *   toCreate DTOs as stub Reservation entities (with DTO fields applied)
     *   toUpdate existing entities (with incoming DTO changes already applied)
     *   unchanged existing entities
     *
     * Loads the corresponding Service entities from ServiceRepository so the calculator
     * can compute per-reservation prices and discounts correctly.
     *
     * applyDiscounts() sets the total and the discount of the booking, this method its subtotal.
     *
     * toCreate reservations are priced on stand-ins: the rows executeOrderedWrites() inserts
     * are built after the booking save. The priced stand-ins are returned, keyed like
     * $diff->toCreate, so each insert carries the money computed here.
     * toUpdate and unchanged reservations are priced on the entities themselves.
     *
     * @param array<string, mixed> $payload
     * @return array<int, \MinPin\Modules\Appointment\Entities\Reservation>|WP_Error priced toCreate
     *         stand-ins keyed by request position, or the price-drift error
     */
    private function recomputePrice(
        Booking $booking,
        \MinPin\Modules\Appointment\BookingService\ReservationDiff $diff,
        ?\MinPin\Modules\Appointment\Entities\CouponData $coupon,
        array $payload,
    ): array|WP_Error {
        // ---------------------------------------------------------------
        // 1. Build the post-diff reservation list (final state).
        //    toCreate: create stub Reservation entities from DTOs.
        //    toUpdate: apply incoming DTO fields onto existing entity clones
        //              so pricing reflects the new slot/service/capacity.
        //    unchanged: carry existing entities as-is.
        // ---------------------------------------------------------------
        $workingReservations = [];
        $pricedCreates       = [];

        foreach ($diff->toCreate as $position => $dto) {
            $res = new \MinPin\Modules\Appointment\Entities\Reservation();
            $res->setServiceId((int) ($dto['service_id'] ?? 0));
            $res->setEmployeeId((int) ($dto['employee_id'] ?? 0));
            if (isset($dto['capacity'])) {
                $res->setCapacity((int) $dto['capacity']);
            }
            // Populate start/end so PriceCalculator's coupon path (which reads
            // $reservation->getStart()->getLocal()) sees the real slot timestamp
            // rather than the DateTimeUtc::now() default baked into the ctor.
            $this->syncReservationStartEndFromDto($res, $dto);
            $workingReservations[]    = $res;
            $pricedCreates[$position] = $res;
        }

        $agreed = $diff->unchanged; // visits that keep the price agreed at booking time
        $priced = static fn (\MinPin\Modules\Appointment\Entities\Reservation $r): array
            => [$r->getServiceId(), $r->getEmployeeId(), $r->getCapacity()];

        foreach ($diff->toUpdate as $pair) {
            $before = $priced($pair['existing']);
            // Apply incoming DTO changes so pricing uses the updated values.
            $this->applyDtoToReservation($pair['existing'], $pair['incoming']);
            // applyDtoToReservation sets start_gmt strings; also sync the
            // DateTimeUtc objects so coupon/date logic in applyDiscounts sees the
            // updated slot.
            $this->syncReservationStartEndFromDto($pair['existing'], $pair['incoming']);
            $workingReservations[] = $pair['existing'];
            if ($priced($pair['existing']) === $before) {
                $agreed[] = $pair['existing']; // only moved to another time
            }
        }

        foreach ($diff->unchanged as $res) {
            $workingReservations[] = $res;
        }

        // ---------------------------------------------------------------
        // 2. Collect unique service_ids from the working set and load them
        //    so PriceCalculator can compute per-reservation prices.
        // ---------------------------------------------------------------
        $serviceIds = array_values(array_unique(array_map(
            fn (\MinPin\Modules\Appointment\Entities\Reservation $r): int => $r->getServiceId(),
            $workingReservations,
        )));

        /** @var array<int, \MinPin\Modules\Appointment\Entities\Service> $serviceMap */
        $serviceMap = !empty($serviceIds) ? $this->serviceRepo->findByIds($serviceIds) : [];

        // ---------------------------------------------------------------
        // 3a. Pre-populate reservation base price (BLOCKER R-2).
        //     toCreate stubs are constructed with price=Money::zero().
        //     applyDiscounts() reads getPrice() to sum totals — so we must
        //     call calculateReservationPrice() for every working reservation
        //     BEFORE invoking applyDiscounts().
        // ---------------------------------------------------------------
        foreach ($workingReservations as $workingRes) {
            if (in_array($workingRes, $agreed, true)) {
                continue; // the price agreed at booking time, not today's price of the service
            }
            $svc = $serviceMap[$workingRes->getServiceId()] ?? null;
            if ($svc !== null) {
                $price = $this->pricing->calculateReservationPrice(
                    $svc,
                    $workingRes->getEmployeeId(),
                    $workingRes->getCapacity(),
                );
                $workingRes->setPrice($price);
            }
        }

        // ---------------------------------------------------------------
        // 3b. Delegate to PriceCalculator with the real service map.
        //     applyDiscounts() populates total (after discount) and discount on the booking.
        // ---------------------------------------------------------------
        $this->pricing->applyDiscounts($booking, $workingReservations, $coupon, $serviceMap);

        // ---------------------------------------------------------------
        // 4. Populate subtotal = total + discount (pre-discount sum).
        // ---------------------------------------------------------------
        $bookingTotal   = $booking->getTotal();
        $bookingDiscount = $booking->getDiscount();
        $currency        = $bookingTotal->getCurrency();
        if ($booking->isNew()) {
            // The currency the booking is priced in is the one it is paid in.
            $booking->setCurrency($currency);
        }

        $subtotalAmount = bcadd($bookingTotal->getAmount(), $bookingDiscount->getAmount(), 10);
        $booking->setSubtotal(\MinPin\Core\ValueObjects\Money::from($subtotalAmount, $currency));

        // Apply resolved coupon onto the booking entity
        if ($coupon !== null) {
            $booking->setCouponId($coupon->id);
            $booking->setCouponCode($coupon->code);
        } elseif (!$booking->isNew() && $this->payloadRemovesCoupon($payload)) {
            // An explicit empty coupon removes it; an update without coupon keys keeps it.
            $booking->setCouponId(null);
            $booking->setCouponCode('');
        }

        // ---------------------------------------------------------------
        // 5. Price-drift guard: if client submitted a `totals.total`, compare
        //    with the recomputed total. Reject if diff > 0.01 (BLOCKER 2a).
        // ---------------------------------------------------------------
        $clientTotals = $payload['totals'] ?? null;
        if (is_array($clientTotals) && isset($clientTotals['total'])) {
            $clientTotal    = (string) $clientTotals['total'];
            $computedTotal  = $booking->getTotal()->getAmount();
            $epsilon        = '0.01';

            if (bccomp($this->bcabs($clientTotal, $computedTotal), $epsilon, 2) > 0) {
                return new WP_Error(
                    'minpin_price_mismatch',
                    sprintf(
                        'Client-submitted total (%s) differs from computed total (%s) by more than %s.',
                        $clientTotal,
                        $computedTotal,
                        $epsilon,
                    ),
                    [
                        'status'         => 400,
                        'client_total'   => $clientTotal,
                        'computed_total' => $computedTotal,
                    ]
                );
            }
        }

        return $pricedCreates;
    }

    /**
     * True when the payload explicitly removes the booking's coupon: `coupon_code` sent
     * as null or '' without a positive `coupon_id`, or `coupon_id` sent as null or 0 without a
     * non-empty `coupon_code`. A payload with neither key does not remove it.
     *
     * @param array<string, mixed> $payload
     */
    private function payloadRemovesCoupon(array $payload): bool
    {
        $code    = $payload['coupon_code'] ?? null;
        $hasCode = $code !== null && $code !== '';
        $hasId   = isset($payload['coupon_id']) && (int) $payload['coupon_id'] > 0;

        return (array_key_exists('coupon_code', $payload) && !$hasCode && !$hasId)
            || (array_key_exists('coupon_id', $payload) && !$hasId && !$hasCode);
    }

    /**
     * Compute absolute difference between two decimal strings using bcmath.
     *
     * @param string $a First decimal.
     * @param string $b Second decimal.
     * @return string Absolute difference as decimal string.
     */
    private function bcabs(string $a, string $b): string
    {
        $diff = bcsub($a, $b, 10);
        return bccomp($diff, '0', 10) >= 0 ? $diff : bcsub('0', $diff, 10);
    }

    /** The logged-in WordPress user id, or null (no user, or WordPress not loaded). */
    private function currentUserId(): ?int
    {
        $id = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;

        return $id > 0 ? $id : null;
    }

    // -----------------------------------------------------------------------
    // Step 11 — FSM transition validation
    // -----------------------------------------------------------------------

    /**
     * Validate that the requested status transition is allowed by the FSM.
     * Skipped on create (no "from" state).
     *
     * @param array<string, mixed> $payload
     * @param ?BookingStatus $initialStatus the status resolveInitialStatus() already computed
     *        for this attempt when $booking->isNew(); null for an update (unused there)
     * @return WP_Error|null
     */
    private function validateFsmTransition(Booking $booking, array $payload, ?BookingStatus $initialStatus): ?WP_Error
    {
        if ($booking->isNew()) {
            // No from-status on create — skip FSM check.
            $this->fsm->validateOnCreate($initialStatus ?? BookingStatus::Draft);
            return null;
        }

        if (!isset($payload['status'])) {
            return null; // No status change requested.
        }

        $toStatus = \MinPin\Modules\Appointment\Enums\BookingStatus::from((string) $payload['status']);

        try {
            $this->fsm->validateTransition($booking->getStatus(), $toStatus);
        } catch (\MinPin\Modules\Appointment\Exceptions\InvalidStatusTransitionException $e) {
            return ErrorFactory::invalidStatusTransition($e->getFrom(), $e->getTo(), $e->getAllowed());
        }

        return null;
    }

    // -----------------------------------------------------------------------
    // Private utilities
    // -----------------------------------------------------------------------

    /**
     * Trusted reverse-proxy CIDRs from the single source.
     * Empty list when not configured: the client IP is REMOTE_ADDR.
     *
     * @return string[]
     */
    private function trustedProxies(): array
    {
        return ($this->trustedProxies ?? new TrustedProxies())->cidrs();
    }
}
