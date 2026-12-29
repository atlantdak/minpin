<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Bookings;

use MinPin\Core\Contracts\EventDispatcherInterface;
use MinPin\Core\Customers\CustomerRepository;
use MinPin\Core\Database\TransactionRunner;
use MinPin\Core\Log;
use MinPin\Core\Payments\GatewayRegistry;
use MinPin\Core\Payments\Payment;
use MinPin\Core\Payments\PaymentAggregationService;
use MinPin\Core\Payments\PaymentRepository;
use MinPin\Core\Payments\Refund;
use MinPin\Core\Payments\RefundRepository;
use MinPin\Modules\Appointment\BookingService\BookingWritePipelineInterface;
use MinPin\Modules\Appointment\Entities\Booking;
use MinPin\Modules\Appointment\Enums\BookingOrigin;
use MinPin\Modules\Appointment\Enums\BookingStatus;
use MinPin\Modules\Appointment\Payments\BookingPayability;
use MinPin\Modules\Appointment\Repositories\BookingRepository;
use MinPin\Modules\Appointment\Repositories\ReservationRepository;
use MinPin\Modules\Appointment\Scope\UnscopedSurfaceGate;
use MinPin\Modules\Appointment\Rest\Payments\PaymentsSerializer;
use MinPin\Modules\Appointment\Rest\Refunds\RefundsSerializer;
use MinPin\Modules\Appointment\Support\EntityLabelResolver;
use MinPin\Modules\Appointment\Support\ReservationLabelSet;
use MinPin\WordPress\Rest\CapChecker;
use MinPin\WordPress\Rest\ErrorFactory;
use MinPin\WordPress\Rest\PipelineContext;
use MinPin\WordPress\Rest\ResponsePipeline;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * API Bookings controller — read-path only (GET list + GET single).
 *
 * POST/PUT/DELETE stubs return 501 `rest_not_yet_implemented` until M5 write-path
 * is implemented. This allows route registration to proceed and the SPA to discover
 * the endpoint shape without triggering accidental mutations.
 *
 * ## N+1 avoidance
 * For list requests, payment_status is fetched via a single batch call:
 *   PaymentAggregationService::aggregateMany(int[] $bookingIds)
 * Result is keyed by booking ID and passed to BookingsSerializer::toArray() as the
 * $paymentStatusOverride parameter — preventing one aggregate() call per booking.
 *
 * ## Subquery pattern
 * When BookingFilterBuilder emits '__reservation_subquery', BookingRepository::findAll()
 * handles the native IN (SELECT booking_id FROM reservations WHERE ...) logic via
 * buildRestQuery(). Criteria keys prefixed with __ are stripped or forwarded as
 * appropriate — see stripPostFilterMetaCriteria().
 *
 * ## Field gating
 * FieldGateFilter in ResponsePipeline strips fields with 'required_cap' from the
 * schema when the caller lacks the capability (e.g. customer.email/phone gated on
 * minpin_read_customers_pii — both on the snapshot and on the embedded customer).
 *
 * @see /wp-content/plugins/minpin/docs/superpowers/plans/2026-04-18-phase-5b3a-3-booking-core.md §Task 24
 * @see /wp-content/plugins/minpin/docs/superpowers/specs/2026-04-16-phase-5b3a-wc-style-api-design.md §3.1
 */
class BookingsController extends WP_REST_Controller
{
    private const READ_CAP   = 'minpin_read_bookings';
    private const MANAGE_CAP = 'minpin_manage_bookings';

    /** Payments and refunds on GET /bookings/{id} (spec F46). */
    private const READ_PAYMENTS_CAP = 'minpin_read_payments';

    /** Customers' email and phone; also the field gate of BookingsSerializer. */
    private const READ_PII_CAP = 'minpin_read_customers_pii';

    /** Module type of appointment payments, as PaymentAggregationService reads them. */
    private const PAYMENT_MODULE_TYPE = 'appointment';

    /** The request's single transaction owner. */
    private readonly TransactionRunner $tx;

    /** Payment states in which the site holds the customer's money. */
    private const RETAINED = ['paid', 'partial', 'partially_refunded'];

    public function __construct(
        private readonly BookingRepository $repo,
        private readonly BookingsSerializer $serializer,
        private readonly BookingFilterBuilder $filterBuilder,
        private readonly PaymentAggregationService $agg,
        private readonly ResponsePipeline $pipeline,
        private readonly CapChecker $capChecker,
        /** @var \MinPin\WordPress\Rest\EmbedProvider[] */
        private readonly array $embedProviders = [],
        /**
         * Optional ReservationRepository for batch-loading reservations on list requests.
         * When null, each booking's lazy-loader calls findAllByBooking() individually (N+1).
         * Injected by AppointmentModule to enable batch loading (SHOULD FIX 1, M4 round-1).
         */
        private readonly ?ReservationRepository $reservationRepo = null,
        /**
         * Write-path pipeline for POST/PUT/DELETE mutations.
         * When null, those methods return 501.
         * Injected in M5 via AppointmentModule::registerRestSlices() builder closure.
         *
         */
        private readonly ?BookingWritePipelineInterface $writePipeline = null,
        /**
         * Event dispatcher for post-commit domain events in the hard-delete path.
         * When null, events are silently skipped (backward-compat for tests that don't inject it).
         */
        private readonly ?EventDispatcherInterface $eventDispatcher = null,
        /**
         * Only a fallback source for the TransactionRunner when $tx is null (unit tests).
         * Production passes $tx and leaves this null.
         */
        private readonly ?\wpdb $wpdb = null,
        /**
         * Resolves service/employee/location IDs to names so nested reservations carry
         * service_name/employee_name/location_name. When null, those fields
         * serialize as null (backward-compat for tests that don't inject it).
         */
        private readonly ?EntityLabelResolver $labelResolver = null,
        /**
         * The request's single transaction owner, Plugin::transactionRunner().
         * Null only in unit tests: a runner over $wpdb, or over $GLOBALS['wpdb'] when $wpdb is null.
         */
        ?TransactionRunner $tx = null,
        /**
         * Profiles for bookings whose customer snapshot has no name (spec F45): one
         * findByIds() per response. When null, the snapshot is serialized as stored.
         */
        private readonly ?CustomerRepository $customerRepo = null,
        /**
         * Payments and refunds of one booking for GET /bookings/{id} (spec F46). When either
         * is null the item carries neither key.
         */
        private readonly ?PaymentRepository $paymentRepo = null,
        private readonly ?RefundRepository $refundRepo = null,
        /** What the gateways tell about these payments. Null only in unit tests. */
        private readonly ?GatewayRegistry $gateways = null,
        /** Null only in unit tests. */
        private readonly ?BookingHistory $history = null,
    ) {
        $this->tx        = $tx ?? new TransactionRunner($this->wpdb ?? $GLOBALS['wpdb']);
        $this->namespace = 'minpin/v1';
        $this->rest_base = 'bookings';
    }

    /**
     * Batch-resolve service/employee/location labels for a set of bookings'
     * reservations into a single ReservationLabelSet (one query per entity type, no
     * N+1). Returns null when no resolver is injected or there are no reservations.
     *
     * @param Booking[] $bookings
     */
    private function buildReservationLabels(array $bookings): ?ReservationLabelSet
    {
        if ($this->labelResolver === null) {
            return null;
        }

        $serviceIds  = [];
        $employeeIds = [];
        $locationIds = [];
        foreach ($bookings as $booking) {
            foreach ($booking->getReservations() as $reservation) {
                $sid = $reservation->getServiceId();
                if ($sid) {
                    $serviceIds[] = $sid;
                }
                $eid = $reservation->getEmployeeId();
                if ($eid) {
                    $employeeIds[] = $eid;
                }
                $lid = $reservation->getLocationId();
                if ($lid) {
                    $locationIds[] = $lid;
                }
            }
        }

        if (empty($serviceIds) && empty($employeeIds) && empty($locationIds)) {
            return null;
        }

        return new ReservationLabelSet(
            $this->labelResolver->serviceLabels($serviceIds),
            $this->labelResolver->employeeLabels($employeeIds),
            $this->labelResolver->locationLabels($locationIds),
        );
    }

    public function register_routes(): void
    {
        register_rest_route($this->namespace, '/' . $this->rest_base, [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'get_items'],
                'permission_callback' => [$this, 'permission_callback'],
                'args'                => $this->collection_args(),
            ],
            [
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'create_item'],
                'permission_callback' => [$this, 'permission_callback'],
            ],
        ]);

        register_rest_route($this->namespace, '/' . $this->rest_base . '/export', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'export_items'],
            'permission_callback' => [$this, 'permission_callback'],
            'args'                => $this->export_args(),
        ]);

        register_rest_route($this->namespace, '/' . $this->rest_base . '/(?P<id>[\d]+)', [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'get_item'],
                'permission_callback' => [$this, 'permission_callback'],
                'args'                => [
                    'id' => ['type' => 'integer', 'sanitize_callback' => 'absint'],
                ],
            ],
            [
                'methods'             => WP_REST_Server::EDITABLE,
                'callback'            => [$this, 'update_item'],
                'permission_callback' => [$this, 'permission_callback'],
            ],
            [
                'methods'             => WP_REST_Server::DELETABLE,
                'callback'            => [$this, 'delete_item'],
                'permission_callback' => [$this, 'permission_callback'],
            ],
        ]);

        register_rest_route($this->namespace, '/' . $this->rest_base . '/(?P<id>[\d]+)/log', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'add_log_entry'],
            'permission_callback' => [$this, 'permission_callback'],
            'args'                => ['text' => ['type' => 'string', 'required' => true]],
        ]);
    }

    // ---------------------------------------------------------------------------
    // Permission
    // ---------------------------------------------------------------------------

    /**
     * @return bool|WP_Error
     */
    public function permission_callback(WP_REST_Request $request)
    {
        $isLoggedIn = function_exists('is_user_logged_in') && is_user_logged_in();
        if (!$isLoggedIn) {
            return ErrorFactory::forbidden(__('Authentication required.', 'minpin'));
        }

        $method = strtoupper($request->get_method() ?: 'GET');

        // Write methods require minpin_manage_bookings
        if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            if (!$this->capChecker->can(self::MANAGE_CAP)) {
                return ErrorFactory::insufficientCapability(self::MANAGE_CAP);
            }
            return true;
        }

        // Read methods require minpin_read_bookings
        if (!$this->capChecker->can(self::READ_CAP)) {
            return ErrorFactory::insufficientCapability(self::READ_CAP);
        }

        return true;
    }

    // ---------------------------------------------------------------------------
    // GET /bookings
    // ---------------------------------------------------------------------------

    public function get_items($request): WP_REST_Response|WP_Error
    {
        /** @var WP_REST_Request $request */

        $criteria = $this->filterBuilder->fromRequest($request);

        // Extract pagination
        $page    = (int) ($criteria['page'] ?? 1);
        $perPage = (int) ($criteria['per_page'] ?? 10);

        $repoCriteria = $this->stripPostFilterMetaCriteria($criteria);

        /** @var list<string>|null $wantedPaymentStatuses */
        $wantedPaymentStatuses = $criteria['__post_filter_payment_status'] ?? null;

        // An empty list: payment_status was given but named no known status
        // (BookingFilterBuilder) — nothing can match.
        if ($wantedPaymentStatuses === []) {
            $response = new WP_REST_Response([], 200);
            $response->header('X-WP-Total',      '0');
            $response->header('X-WP-TotalPages', '0');
            $this->addLinkHeaders($response, $request, $page, 0);

            return $response;
        }

        if ($wantedPaymentStatuses !== null) {
            $repoCriteria['__payment_status'] = $wantedPaymentStatuses;
        }
        $repoCriteria['page']     = $page;
        $repoCriteria['per_page'] = $perPage;

        $bookings = $this->repo->findAll($repoCriteria);
        $total    = $this->repo->count($repoCriteria);

        // Batch-load reservations for N+1 avoidance (SHOULD FIX 1)
        $this->batchLoadReservations($bookings);

        // Batch-fetch payment aggregates for N+1 avoidance
        $bookingIds  = array_filter(array_map(fn (Booking $b) => $b->getId(), $bookings));
        $aggregates  = !empty($bookingIds) ? $this->agg->aggregateMany(array_values($bookingIds)) : [];

        $context = $request->get_param('context') ?: 'view';
        $labels  = $this->buildReservationLabels($bookings);
        $items   = [];
        foreach ($bookings as $booking) {
            $bookingId       = $booking->getId();
            $paymentStatus   = ($bookingId !== null && isset($aggregates[$bookingId]))
                ? $aggregates[$bookingId]->status
                : 'unpaid';
            $items[]         = $this->serializer->toArray($booking, $context, $paymentStatus, $labels);
        }

        // Apply pipeline (FieldGate → Embed → FieldsTrim). Profile names go in first, so the
        // field gate also covers contacts that came from a profile (spec F45).
        $items = $this->applyPipeline($this->fillCustomersFromProfiles($items), $request);

        $totalPages = $total === 0 ? 0 : (int) ceil($total / max(1, $perPage));

        $response = new WP_REST_Response($items, 200);
        $response->header('X-WP-Total', (string) $total);
        $response->header('X-WP-TotalPages', (string) $totalPages);
        $this->addLinkHeaders($response, $request, $page, $totalPages);

        return $response;
    }

    /**
     * A free booking has nothing to pay, so it is not among the unpaid.
     *
     * @param list<string> $wanted
     */
    private function matchesPayment(Booking $booking, string $paymentStatus, array $wanted): bool
    {
        return in_array($paymentStatus, $wanted, true)
            && !($paymentStatus === 'unpaid' && $booking->getTotal()->isZero());
    }

    // ---------------------------------------------------------------------------
    // GET /bookings/export
    // ---------------------------------------------------------------------------

    /** Bookings read per export request: the memory of one request, whatever the size of the file. */
    private const EXPORT_PORTION = 500;

    private const LOG_ENTRY_LENGTH = 1000;

    /**
     * One portion of the CSV file with the bookings of the current list filters, newest first.
     *
     * The caller repeats the request with `cursor` = `next_cursor` and joins the `csv` parts until
     * `next_cursor` is null. The first portion carries the byte order mark and the column names.
     * Rows go through the same scope, serializer, profile names and field gate as GET /bookings.
     *
     * @param WP_REST_Request $request
     */
    public function export_items($request): WP_REST_Response|WP_Error
    {
        $cursor = $request->get_param('cursor');
        $cursor = $cursor !== null && $cursor !== '' ? (int) $cursor : null;

        try {
            return new WP_REST_Response($this->exportPortion($request, $cursor), 200);
        } catch (\Throwable $e) {
            Log::error('MinPin bookings export error: ' . $e->getMessage());

            return ErrorFactory::custom(
                'minpin_export_failed',
                __('The bookings could not be exported. Try again.', 'minpin'),
                500,
            );
        }
    }

    /** @return array{csv: string, count: int, next_cursor: int|null} */
    private function exportPortion(WP_REST_Request $request, ?int $cursor): array
    {
        $criteria = $this->filterBuilder->fromRequest($request);
        /** @var list<string>|null $wantedPaymentStatuses */
        $wantedPaymentStatuses = $criteria['__post_filter_payment_status'] ?? null;

        // An empty list names no known payment status: nothing matches (see get_items()).
        $bookings = $wantedPaymentStatuses === []
            ? []
            : $this->repo->findExportPage($this->stripPostFilterMetaCriteria($criteria), $cursor, self::EXPORT_PORTION);
        $this->batchLoadReservations($bookings);

        $ids        = array_values(array_filter(array_map(static fn (Booking $b): ?int => $b->getId(), $bookings)));
        $aggregates = $ids !== [] ? $this->agg->aggregateMany($ids) : [];
        $labels     = $this->buildReservationLabels($bookings);

        cache_users(array_filter(array_merge(...array_map(
            static fn (Booking $b): array => [$b->getCreatedBy(), $b->getCancellation()?->userId],
            $bookings,
        ))));

        $items = [];
        foreach ($bookings as $booking) {
            $paymentStatus = ($aggregates[$booking->getId()] ?? null)?->status ?? 'unpaid';
            if ($wantedPaymentStatuses === null || $this->matchesPayment($booking, $paymentStatus, $wantedPaymentStatuses)) {
                $items[] = $this->serializer->toArray($booking, 'edit', $paymentStatus, $labels);
            }
        }
        // A request of its own: `_fields` or `_embed` of the caller must not change the columns.
        $items = $this->applyPipeline(
            $this->fillCustomersFromProfiles($items),
            new WP_REST_Request('GET', '/' . $this->namespace . '/' . $this->rest_base . '/export'),
        );

        $withContacts = $this->capChecker->can(self::READ_PII_CAP);
        $details      = $withContacts ? new AddonBookingDetails() : null;
        $known        = $details?->values(array_column($items, 'id'));
        $formatter    = new BookingsCsvFormatter(
            wp_timezone_string(),
            $withContacts,
            $this->capChecker->can(self::READ_PAYMENTS_CAP),
            $details?->labels() ?? [],
        );
        $payments = $ids !== [] && $this->capChecker->can(self::READ_PAYMENTS_CAP)
            ? ($this->paymentRepo?->findByModuleBookingIds('appointment', $ids) ?? [])
            : [];
        $csv = $cursor === null ? $formatter->header() : '';
        foreach ($items as $item) {
            $csv .= $formatter->row(
                $item,
                $aggregates[$item['id']] ?? null,
                $known[$item['id']] ?? [],
                $payments[$item['id']] ?? [],
            );
        }

        return [
            'csv'         => $csv,
            'count'       => count($items),
            'next_cursor' => count($bookings) === self::EXPORT_PORTION ? end($bookings)->getId() : null,
        ];
    }

    // ---------------------------------------------------------------------------
    // GET /bookings/{id}
    // ---------------------------------------------------------------------------

    public function get_item($request): WP_REST_Response|WP_Error
    {
        /** @var WP_REST_Request $request */

        $id      = (int) $request->get_param('id');
        $booking = $this->repo->findById($id);

        if ($booking === null) {
            return ErrorFactory::custom('minpin_booking_not_found', __('Booking not found.', 'minpin'), 404);
        }

        /** @var Booking $booking */
        $context = $request->get_param('context') ?: 'view';
        $labels  = $this->buildReservationLabels([$booking]);
        $data    = $this->serializer->toArray($booking, $context, null, $labels);
        if ($context !== 'embed') {
            // Spec F46: the item carries its payments and refunds (minpin_read_payments only).
            $data = $this->withPaymentsAndRefunds($data, $id);
            if ($this->capChecker->can(self::READ_PII_CAP)) {
                $data['addon_details'] = (new AddonBookingDetails())->of($id);
            }
            $data['addon_actions'] = AddonBookingActions::of($booking);
        }
        $items   = $this->applyPipeline($this->fillCustomersFromProfiles([$data]), $request);
        if ($this->history !== null && filter_var($request->get_param('_embed') ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $items[0]['_embedded']['activity_log'] = $this->history->of($id, $this->capChecker->can(self::READ_PAYMENTS_CAP));
        }

        return new WP_REST_Response($items[0] ?? [], 200);
    }

    /** POST /bookings/{id}/log — a note of staff in the history of the booking. */
    public function add_log_entry(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $id = (int) $request->get_param('id');
        if ($this->repo->findById($id) === null) {
            return ErrorFactory::bookingNotFound();
        }
        $text = trim(sanitize_textarea_field((string) $request->get_param('text')));
        if ($text === '' || mb_strlen($text) > self::LOG_ENTRY_LENGTH) {
            /* translators: %d: number of characters. */
            return ErrorFactory::custom('minpin_invalid_log_entry', sprintf(__('Write a note of up to %d characters.', 'minpin'), self::LOG_ENTRY_LENGTH), 422);
        }
        $this->history?->add($id, $text);

        return new WP_REST_Response(['saved' => true], 201);
    }

    // ---------------------------------------------------------------------------
    // POST — create booking
    // ---------------------------------------------------------------------------

    /**
     * POST /bookings — create a new booking.
     *
     * Delegates entirely to BookingWritePipeline::createOrUpdate().
     * Returns 201 on success (pipeline sets the status code).
     * Returns WP_Error on any validation, FSM, or DB failure.
     *
     * When $writePipeline is null, returns 501.
     */
    public function create_item($request): WP_REST_Response|WP_Error
    {
        /** @var WP_REST_Request $request */

        if ($this->writePipeline === null) {
            return new WP_REST_Response(
                ['code' => 'rest_not_yet_implemented', 'message' => 'POST /bookings is not yet implemented.'],
                501,
            );
        }

        $sent = $request->get_params()['reservations'] ?? null;
        if ($sent === null || $sent === []) {
            // Without a visit there is no time to hold: the booking would block nothing and cost nothing.
            return new WP_Error('rest_invalid_param', 'reservations is required for a new booking.', ['status' => 400, 'param' => 'reservations']);
        }

        return $this->writePipeline->createOrUpdate($request);
    }

    // ---------------------------------------------------------------------------
    // PUT — update booking
    // ---------------------------------------------------------------------------

    /**
     * PUT /bookings/{id} — update an existing booking.
     *
     * Injects the URL param `id` into the request params so the pipeline
     * can distinguish create vs. update. Then delegates to
     * BookingWritePipeline::createOrUpdate().
     *
     * Returns 200 on success (pipeline sets the status code).
     * Returns WP_Error on any validation, FSM, or DB failure.
     *
     * When $writePipeline is null, returns 501.
     */
    public function update_item($request): WP_REST_Response|WP_Error
    {
        /** @var WP_REST_Request $request */

        if ($this->writePipeline === null) {
            return new WP_REST_Response(
                ['code' => 'rest_not_yet_implemented', 'message' => 'PUT /bookings/{id} is not yet implemented.'],
                501,
            );
        }

        // Ensure 'id' is in params so the pipeline takes the update path.
        $id = (int) $request->get_param('id');
        if ($id <= 0) {
            return ErrorFactory::custom('rest_invalid_params', __('Missing or invalid booking id.', 'minpin'), 400);
        }

        return $this->writePipeline->createOrUpdate($request);
    }

    // ---------------------------------------------------------------------------
    // DELETE — cancel or hard-delete booking
    // ---------------------------------------------------------------------------

    /**
     * DELETE /bookings/{id} — cancel a booking (status → cancelled) by default.
     *
     * Spec §5.1 / plan §Task 39:
     *  - Default (no `force`): status transition to Cancelled (invokes FSM).
     *    Implemented by building a synthetic PUT payload and running the pipeline.
     *  - `force=true` + `minpin_manage_bookings` + `manage_options`: hard-delete the booking row.
     *    Refused with 409 if captured payments exist (retention policy).
     *    Only allowed on draft bookings or bookings with no captured payments.
     *
     * Returns 200 with the cancelled booking on soft-delete.
     * Returns 200 with `{ deleted: true }` on hard-delete.
     *
     * When $writePipeline is null, returns 501.
     */
    public function delete_item($request): WP_REST_Response|WP_Error
    {
        /** @var WP_REST_Request $request */

        if ($this->writePipeline === null) {
            return new WP_REST_Response(
                ['code' => 'rest_not_yet_implemented', 'message' => 'DELETE /bookings/{id} is not yet implemented.'],
                501,
            );
        }

        $id    = (int) $request->get_param('id');
        $force = filter_var($request->get_param('force') ?? false, FILTER_VALIDATE_BOOLEAN);

        if ($id <= 0) {
            return ErrorFactory::custom('rest_invalid_params', __('Missing or invalid booking id.', 'minpin'), 400);
        }

        // Hard-delete path: force=true + manage cap + manage_options.
        // manage_options is required in addition to minpin_manage_bookings because the
        // client only offers this action to administrators (BookingDetailView.tsx checks
        // capabilities.manage_options) — the server must enforce the same restriction.
        if ($force) {
            if (!$this->capChecker->can('manage_options')) {
                return ErrorFactory::insufficientCapability('manage_options');
            }
            return $this->hardDeleteBooking($id);
        }

        // Soft-delete path: transition to Cancelled via pipeline.
        // Build a synthetic PUT request that carries id + status=cancelled.
        $request->set_param('id', $id);
        $request->set_param('status', BookingStatus::Cancelled->value);

        return $this->writePipeline->createOrUpdate($request);
    }

    /** Money held on a card counts too: its booking must still be there to take or release it. */
    private function isRetained(int $bookingId): bool
    {
        $money = $this->agg->aggregate($bookingId);

        return in_array($money->status, self::RETAINED, true) || bccomp($money->totalHeld, '0', 2) > 0;
    }

    private function retentionRequired(): WP_Error
    {
        return ErrorFactory::custom(
            'minpin_retention_required',
            __('Cannot hard-delete a booking with captured payments. Issue a refund first.', 'minpin'),
            409,
        );
    }

    /**
     * Hard-delete a booking row plus its reservations.
     *
     * Refused with 409 minpin_retention_required if the booking has any captured payments.
     * Only hard-deletes on draft bookings OR when no captured payments exist.
     *
     * Execution order per spec §5.1 (BLOCKER 5 fix — TX + post-commit event):
     *  1. Load booking (404 if missing).
     *  2. Check payment retention guard (409 if captured payments exist).
     *  3. TransactionRunner::runUnlessError() — joins an outer transaction if one is open.
     *  4. Delete reservations via ReservationRepository::deleteByBooking() inside the transaction.
     *  5. Delete booking via BookingRepository::delete(suppressEvents=true) inside the transaction.
     *  6. The runner commits (or rolls back on a throwable → 500 minpin_booking_error).
     *  7. Dispatch booking.deleted through TransactionRunner::afterCommit().
     *  8. Return 200 {deleted: true, id}.
     *
     * @return WP_REST_Response|WP_Error
     */
    private function hardDeleteBooking(int $id): WP_REST_Response|WP_Error
    {
        $booking = $this->repo->findById($id);
        if ($booking === null) {
            return ErrorFactory::bookingNotFound();
        }

        // Decision 5 of the M4–M5 plan: a hard delete removes every child row, colleagues' included.
        if ($this->repo->currentScope() !== null) {
            return ErrorFactory::custom('minpin_scope_forbidden', __('A scoped user cannot permanently delete a booking.', 'minpin'), 403);
        }

        /** @var Booking $booking */

        // Guard: refuse hard delete if booking has any completed payments (retention policy)
        if ($this->isRetained($id)) {
            return $this->retentionRequired();
        }

        // Snapshot for post-commit event payload (id/uid/status before deletion).
        $bookingId  = $booking->getId();
        $bookingUid = $booking->getUid();
        $bookingStatus = $booking->getStatus()->value;

        // Reservations + booking are removed atomically in the request's transaction.
        // Under the booking and payment locks the retention rule is checked again: a payment may
        // have arrived since, and one still open must find its booking (D10).
        try {
            $outcome = $this->tx->runUnlessError(function () use ($booking, $id): ?WP_Error {
                if ($this->repo->lockById($id) === null) {
                    return ErrorFactory::bookingNotFound();
                }
                $payments = $this->paymentRepo?->lockByBooking('appointment', $id) ?? [];
                if ($this->isRetained($id)) {
                    return $this->retentionRequired();
                }
                if (BookingPayability::freshAttemptSeconds($payments) > 0) {
                    return ErrorFactory::custom('minpin_payment_in_progress', __('The customer may be paying for this booking right now. Try again later.', 'minpin'), 409);
                }

                // Delete reservations before the booking row (FK ordering).
                if ($this->reservationRepo !== null) {
                    $this->reservationRepo->deleteByBooking($id);
                }

                // Delete booking row, suppress event — fires after commit below.
                $this->repo->delete($booking, suppressEvents: true);

                return null;
            });
        } catch (\Throwable $e) {
            return ErrorFactory::internal('minpin_booking_error', $e);
        }

        if ($outcome instanceof WP_Error) {
            return $outcome;
        }

        // After commit: dispatch booking.deleted. If this call joined an outer transaction,
        // the runner holds the callback until that transaction commits.
        // Failure here must NOT be treated as a mutation failure — booking is already deleted.
        $this->tx->afterCommit(function () use ($bookingId, $bookingUid, $bookingStatus): void {
            if ($this->eventDispatcher === null) {
                return;
            }
            try {
                $event = new \stdClass();
                $event->id     = $bookingId;
                $event->uid    = $bookingUid;
                $event->status = $bookingStatus;
                $this->eventDispatcher->dispatch('booking.deleted', $event);
            } catch (\Throwable $e) {
                Log::error('MinPin post-commit booking.deleted event error: ' . $e->getMessage());
            }
        });

        // Note: payment rows are left in place (retained for audit) per retention policy.
        // A future M11 cleanup task will add cascade-delete when PaymentRepository::deleteByBooking exists.

        return new WP_REST_Response(['deleted' => true, 'id' => $id], 200);
    }

    // ---------------------------------------------------------------------------
    // Schema
    // ---------------------------------------------------------------------------

    public function get_item_schema(): array
    {
        return $this->serializer->schema();
    }

    // ---------------------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------------------

    /**
     * Emit RFC 5988 Link: next/prev headers per master spec §7.
     *
     * All current request query params (filters, per_page, etc.) are preserved in the
     * next/prev URLs — only the `page` param is overridden. This ensures that filter params
     * like status[]=pending or employee_id=42 are not silently dropped on paginated responses.
     *
     * Only emits next/prev when applicable (not on single pages).
     */
    private function addLinkHeaders(
        WP_REST_Response $response,
        WP_REST_Request $request,
        int $page,
        int $totalPages,
    ): void {
        $links   = [];
        $baseUrl = rest_url($this->namespace . '/' . $this->rest_base);

        // Derive base query args from the current request, preserving all filter params.
        // Internal meta keys (__*) never appear in the original request — they come only from
        // filterBuilder — so $request->get_params() is clean for Link URL construction.
        $baseArgs = $request->get_params();
        // Remove 'page' — we will set it explicitly per link.
        unset($baseArgs['page']);

        if ($page < $totalPages) {
            $nextArgs = array_merge($baseArgs, ['page' => $page + 1]);
            $nextUrl  = $this->normalizeArrayQueryArgs(add_query_arg($nextArgs, $baseUrl));
            $links[]  = "<{$nextUrl}>; rel=\"next\"";
        }

        if ($page > 1) {
            $prevArgs = array_merge($baseArgs, ['page' => $page - 1]);
            $prevUrl  = $this->normalizeArrayQueryArgs(add_query_arg($prevArgs, $baseUrl));
            $links[]  = "<{$prevUrl}>; rel=\"prev\"";
        }

        if (!empty($links)) {
            $response->header('Link', implode(', ', $links));
        }
    }

    /**
     * Normalize indexed array query params to bare-bracket notation.
     *
     * http_build_query() (and WordPress's add_query_arg() when called with arrays)
     * produces indexed brackets: key%5B0%5D=a&key%5B1%5D=b.
     * WP-REST convention is bare brackets: key%5B%5D=a&key%5B%5D=b.
     *
     * Regex: %5B<digits>%5D → %5B%5D  (URL-encoded [ and ] with optional digits inside)
     */
    private function normalizeArrayQueryArgs(string $url): string
    {
        return (string) preg_replace('/%5B[0-9]+%5D/i', '%5B%5D', $url);
    }

    /**
     * Batch-load reservations for a list of bookings to avoid N+1 DB queries.
     *
     * When $reservationRepo is injected, issues a single
     *   SELECT * FROM minpin_reservations WHERE booking_id IN (...)
     * and injects the result into each booking via setReservationsLoader().
     *
     * When $reservationRepo is null (backward-compat / tests that don't inject it),
     * each booking falls back to its lazy-load closure (one query per booking).
     *
     * @param Booking[] $bookings
     */
    private function batchLoadReservations(array $bookings): void
    {
        if ($this->reservationRepo === null || empty($bookings)) {
            return;
        }

        $ids = array_filter(array_map(fn (Booking $b) => $b->getId(), $bookings));
        if (empty($ids)) {
            return;
        }

        $reservationMap = $this->reservationRepo->findAllByBookingIds(array_values($ids));

        foreach ($bookings as $booking) {
            $bid = $booking->getId();
            if ($bid !== null) {
                $reserved = $reservationMap[$bid] ?? [];
                $booking->setReservationsLoader(fn () => $reserved);
            }
        }
    }

    /**
     * Strip only the meta-keys that must NOT reach the repo.
     *
     * Keys passed through to the repo:
     *   __reservation_subquery — handled by BookingRepository::buildRestQuery()
     *   __or                   — handled by BookingRepository::buildRestQuery()
     *
     * Keys stripped (post-filter / response-time hints):
     *   __post_filter_payment_status — GET /bookings gives it to the repo as __payment_status, the
     *                                  export drops the rows of its portion
     *
     * @param array<string, mixed> $criteria
     * @return array<string, mixed>
     */
    private function stripPostFilterMetaCriteria(array $criteria): array
    {
        /** @var string[] keys that must be stripped before the repo call */
        $postFilterKeys = ['__post_filter_payment_status'];

        return array_filter(
            $criteria,
            static fn (string $key): bool => !in_array($key, $postFilterKeys, true),
            ARRAY_FILTER_USE_KEY,
        );
    }

    /**
     * Add payments[] and refunds[] of one booking (spec F46). Each element is exactly the
     * body GET /payments/{id} and GET /refunds/{id} return in view context — the same
     * serializers. Refunds of every status, like GET /refunds?booking_id=.
     *
     * Only for users with minpin_read_payments and only when both repositories are wired;
     * otherwise $data is returned unchanged, without the two keys.
     *
     * @param array<string, mixed> $data a serialized booking
     * @return array<string, mixed>
     */
    private function withPaymentsAndRefunds(array $data, int $bookingId): array
    {
        if ($this->paymentRepo === null
            || $this->refundRepo === null
            || !$this->capChecker->can(self::READ_PAYMENTS_CAP)
        ) {
            return $data;
        }

        $paymentsSerializer = new PaymentsSerializer($this->gateways);
        $refundsSerializer  = new RefundsSerializer();

        $data['payments'] = array_values(array_map(
            static fn (Payment $payment): array => $paymentsSerializer->toArray($payment, 'view'),
            $this->paymentRepo->findByModuleBooking(self::PAYMENT_MODULE_TYPE, $bookingId),
        ));
        $data['refunds'] = array_values(array_map(
            static fn (Refund $refund): array => $refundsSerializer->toArray($refund, 'view'),
            $this->refundRepo->findAll(['booking_id' => $bookingId]),
        ));

        return $data;
    }

    /**
     * Fill the customer block of serialized bookings whose snapshot has no name from the
     * customer profile (spec F45): seeded and older admin bookings carry customer_id only.
     *
     * One CustomerRepository::findByIds() for the whole response, none when no row needs
     * it. Only rows with an empty name are touched: name from the profile, email and phone
     * where the block has null. Must run before applyPipeline(), whose FieldGateFilter
     * strips customer.email/phone without minpin_read_customers_pii.
     *
     * @param array<int, array<string, mixed>> $items
     * @return array<int, array<string, mixed>>
     */
    private function fillCustomersFromProfiles(array $items): array
    {
        // A scoped viewer never reads the linked profile: a scoped
        // writer can link one by typing its contact. The gate needs only $capChecker.
        if ($this->customerRepo === null || (new UnscopedSurfaceGate($this->capChecker))->isScopedUser()) {
            return $items;
        }

        $ids = [];
        foreach ($items as $item) {
            if ($this->needsProfileName($item)) {
                $ids[(int) $item['customer_id']] = (int) $item['customer_id'];
            }
        }
        if ($ids === []) {
            return $items;
        }

        $profiles = $this->customerRepo->findByIds(array_values($ids));

        foreach ($items as $i => $item) {
            if (!$this->needsProfileName($item)) {
                continue;
            }
            $profile = $profiles[(int) $item['customer_id']] ?? null;
            if ($profile === null) {
                continue;
            }
            $items[$i]['customer']['name'] = $profile->getDisplayName();
            if (($item['customer']['email'] ?? null) === null) {
                $items[$i]['customer']['email'] = $profile->getEmail();
            }
            if (($item['customer']['phone'] ?? null) === null) {
                $items[$i]['customer']['phone'] = self::profilePhone($profile);
            }
        }

        return $items;
    }

    /**
     * The phone a profile contributes: the raw phone, else phone_e164 — a customer created with
     * an email keeps phone empty and only phone_e164 (spec F45).
     */
    private static function profilePhone(\MinPin\Core\Customers\Customer $profile): ?string
    {
        $phone = $profile->getPhone();
        if ($phone !== null && trim($phone) !== '') {
            return $phone;
        }

        return $profile->getPhoneE164();
    }

    /** @param array<string, mixed> $item a serialized booking */
    private function needsProfileName(array $item): bool
    {
        return isset($item['customer_id'], $item['customer'])
            && is_array($item['customer'])
            && ($item['customer']['name'] ?? '') === '';
    }

    /**
     * Apply the response pipeline (FieldGate → Embed → FieldsTrim).
     *
     * Embed providers are passed from the $embedProviders constructor parameter so that
     * _embed=true requests trigger actual resolution (not silently skipped due to empty
     * providers array). See BLOCKER 7 — M4 round-1 review.
     *
     * @param array<int, array<string, mixed>> $items
     * @return array<int, array<string, mixed>>
     */
    private function applyPipeline(array $items, mixed $request): array
    {
        $ctx = new PipelineContext(
            capChecker: $this->capChecker->asClosure(),
            providers: $this->embedProviders,
        );
        return $this->pipeline->apply($items, $this->get_item_schema(), $request, $ctx);
    }

    /**
     * The filters of the list and the export cursor. Page, sort and context do not apply.
     *
     * @return array<string, mixed>
     */
    private function export_args(): array
    {
        $filters = array_diff_key(
            $this->collection_args(),
            array_flip(['page', 'per_page', 'orderby', 'order', 'context']),
        );

        return $filters + ['cursor' => ['type' => 'integer', 'minimum' => 1]];
    }

    /** @return array<string, mixed> */
    private function collection_args(): array
    {
        return [
            'page'            => ['type' => 'integer', 'default' => 1,  'minimum' => 1],
            'per_page'        => ['type' => 'integer', 'default' => 10, 'minimum' => 1, 'maximum' => 100],
            'status'          => ['type' => ['string', 'array'], 'items' => ['type' => 'string']],
            'customer_id'     => ['type' => 'integer'],
            'employee_id'     => ['type' => 'integer'],
            'service_id'      => ['type' => 'integer'],
            'location_id'     => ['type' => 'integer'],
            'after'           => ['type' => 'string', 'format' => 'date-time'],
            'before'          => ['type' => 'string', 'format' => 'date-time'],
            'slot_from'       => ['type' => 'string', 'format' => 'date-time'],
            'slot_to'         => ['type' => 'string', 'format' => 'date-time'],
            'payment_status'  => [
                'type'  => ['string', 'array'],
                'items' => [
                    'type' => 'string',
                    'enum' => ['unpaid', 'partial', 'paid', 'partially_refunded', 'refunded'],
                ],
            ],
            'origin'          => ['type' => ['string', 'array'], 'items' => ['type' => 'string', 'enum' => BookingOrigin::filterValues()]],
            'coupon_code'     => ['type' => 'string'],
            'min_total'       => ['type' => 'string'],
            'max_total'       => ['type' => 'string'],
            'search'          => ['type' => 'string'],
            'orderby'         => ['type' => 'string', 'enum' => ['id', 'date_created_gmt', 'status', 'total', 'visit_start']],
            'order'           => ['type' => 'string', 'enum' => ['asc', 'desc']],
            'context'         => ['type' => 'string', 'enum' => ['view', 'edit', 'embed'], 'default' => 'view'],
        ];
    }
}
