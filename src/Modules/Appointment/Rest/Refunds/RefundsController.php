<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Refunds;

use MinPin\Core\Log;
use MinPin\Core\Payments\GatewayRegistry;
use MinPin\Core\Payments\Payment;
use MinPin\Core\Payments\PaymentRepository;
use MinPin\Core\Payments\Refund;
use MinPin\Core\Payments\RefundExceedsBalanceException;
use MinPin\Core\Payments\RefundGatewayFailedException;
use MinPin\Core\Payments\RefundInProgressException;
use MinPin\Core\Payments\RefundInvalidAmountException;
use MinPin\Core\Payments\RefundIssuanceService;
use MinPin\Core\Payments\RefundPaymentNotCompletedException;
use MinPin\Core\Payments\RefundRepository;
use MinPin\Core\Security\IdempotencyClaim;
use MinPin\Core\Security\IdempotencyStore;
use MinPin\Modules\Appointment\Repositories\BookingRepository;
use MinPin\Modules\Appointment\Scope\BookingScope;
use MinPin\Modules\Appointment\Scope\BookingScopeSource;
use MinPin\Modules\Appointment\Scope\UnscopedSurfaceGate;
use MinPin\WordPress\Rest\CapChecker;
use MinPin\WordPress\Rest\ErrorFactory;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * API Refunds controller — CRUD (no PUT — refunds are immutable).
 *
 * Routes (namespace minpin/v1):
 *   GET    /refunds              — list with filters (payment_id, booking_id, status, created_by)
 *   POST   /refunds              — create via RefundIssuanceService. A payment made online is
 *                                  refunded at its gateway, unless gateway_refund_id says it
 *                                  already was. Send an Idempotency-Key: a retry replays.
 *   GET    /refunds/{id}         — single refund
 *   DELETE /refunds/{id}         — void a refund entered by hand; 409 if completed (permanent audit
 *                                  trail) or sent to a gateway
 *
 * Permission:
 *   GET list/single: minpin_read_payments OR minpin_manage_payments; context=edit only the latter
 *                    (it carries the gateway refund id, the author and the metadata)
 *   POST / DELETE:   minpin_manage_payments
 *
 * Scope (capability M5): a restricted viewer lists refunds only with booking_id of a booking
 * it can see (anything else is an empty page), and GET /refunds/{id} is 404 unless the
 * refund's booking is visible. $bookings must be a scoped BookingRepository.
 *
 * Spec: B-2 design §1.3.
 *
 */
class RefundsController extends WP_REST_Controller
{
    private const MANAGE_CAP = 'minpin_manage_payments';
    private const READ_CAP   = 'minpin_read_payments';
    private const IDEMPOTENCY_TTL = 86400;

    public function __construct(
        private readonly RefundRepository    $refundRepo,
        private readonly PaymentRepository   $paymentRepo,
        private readonly RefundsSerializer   $serializer,
        private readonly RefundIssuanceService $issuanceService,
        private readonly CapChecker          $capChecker,
        private readonly ?BookingRepository  $bookings = null,
        private readonly ?BookingScopeSource $scope = null,
        /** Without it every refund is only recorded and no gateway is asked to send money back. */
        private readonly ?GatewayRegistry    $gateways = null,
        private readonly ?IdempotencyStore   $idempotency = null,
    ) {
        $this->namespace = 'minpin/v1';
        $this->rest_base = 'refunds';
    }

    public function register_routes(): void
    {
        register_rest_route($this->namespace, '/' . $this->rest_base, [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'get_items'],
                'permission_callback' => [$this, 'read_permission_callback'],
                'args'                => $this->collection_args(),
            ],
            [
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'create_item'],
                'permission_callback' => [$this, 'manage_permission_callback'],
                'args'                => $this->create_args(),
            ],
        ]);

        register_rest_route($this->namespace, '/' . $this->rest_base . '/(?P<id>[\d]+)', [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'get_item'],
                'permission_callback' => [$this, 'read_permission_callback'],
                'args'                => ['id' => ['type' => 'integer', 'sanitize_callback' => 'absint']],
            ],
            [
                'methods'             => WP_REST_Server::DELETABLE,
                'callback'            => [$this, 'delete_item'],
                'permission_callback' => [$this, 'manage_permission_callback'],
                'args'                => ['id' => ['type' => 'integer', 'sanitize_callback' => 'absint']],
            ],
        ]);
    }

    // -----------------------------------------------------------------------
    // Permissions
    // -----------------------------------------------------------------------

    /**
     * @param WP_REST_Request $request
     * @return bool|WP_Error
     */
    public function read_permission_callback($request)
    {
        if ($this->capChecker->can(self::MANAGE_CAP)) {
            return true;
        }
        if ((string) $request->get_param('context') === 'edit') {
            return ErrorFactory::insufficientCapability(self::MANAGE_CAP);
        }
        return $this->capChecker->can(self::READ_CAP) ?: ErrorFactory::insufficientCapability(self::READ_CAP);
    }

    /**
     * @param WP_REST_Request $request
     * @return bool|WP_Error
     */
    public function manage_permission_callback($request)
    {
        if (!$this->capChecker->can(self::MANAGE_CAP)) {
            return ErrorFactory::insufficientCapability(self::MANAGE_CAP);
        }
        // Issuing or voiding a refund reaches any payment: never for a scoped user, whatever
        // combination of roles gave them the capability.
        return (new UnscopedSurfaceGate($this->capChecker))->check() ?? true;
    }

    // -----------------------------------------------------------------------
    // GET /refunds
    // -----------------------------------------------------------------------

    public function get_items($request): WP_REST_Response|WP_Error
    {
        $criteria = $this->buildCriteria($request);

        $scope = $this->scoped();
        if ($scope !== null && !$this->bookingIsVisible($scope, $criteria['booking_id'] ?? null)) {
            return $this->emptyPage();
        }

        // Extract pagination meta-keys before passing to repo.
        // WpDataStore::buildWhere() does not know about page/per_page, so they
        // would leak into WHERE clause (e.g. "WHERE page = 2 AND per_page = 5").
        // Translate them to limit/offset for findAll() and keep count() clean.
        $page    = (int) ($criteria['page'] ?? 1);
        $perPage = (int) ($criteria['per_page'] ?? 10);
        unset($criteria['page'], $criteria['per_page']);

        // count() must reflect all matching rows (no LIMIT) — pass clean filter criteria.
        $total = $this->refundRepo->count($criteria);

        // Translate page/per_page to limit/offset for findAll().
        $listCriteria            = $criteria;
        $listCriteria['limit']   = $perPage;
        $listCriteria['offset']  = ($page - 1) * $perPage;

        $refunds = $this->refundRepo->findAll($listCriteria);

        $context = (string) ($request->get_param('context') ?: 'view');
        $items   = array_map(fn (Refund $r) => $this->serializer->toArray($r, $context), $refunds);

        $totalPages = $total === 0 ? 0 : (int) ceil($total / max(1, $perPage));

        $response = new WP_REST_Response($items, 200);
        $response->header('X-WP-Total',      (string) $total);
        $response->header('X-WP-TotalPages', (string) $totalPages);

        return $response;
    }

    // -----------------------------------------------------------------------
    // GET /refunds/{id}
    // -----------------------------------------------------------------------

    public function get_item($request): WP_REST_Response|WP_Error
    {
        $id     = (int) $request->get_param('id');
        $refund = $this->refundRepo->findById($id);

        if ($refund === null) {
            return $this->refundNotFound();
        }

        $scope = $this->scoped();
        if ($scope !== null && !$this->bookingIsVisible($scope, $refund->getBookingId())) {
            return $this->refundNotFound();
        }

        $context = (string) ($request->get_param('context') ?: 'view');
        return new WP_REST_Response($this->serializer->toArray($refund, $context), 200);
    }

    // -----------------------------------------------------------------------
    // POST /refunds — create via RefundIssuanceService
    // -----------------------------------------------------------------------

    public function create_item($request): WP_REST_Response|WP_Error
    {
        $header = $this->idempotency !== null ? (string) $request->get_header('Idempotency-Key') : '';
        if ($header === '') {
            return $this->create($request);
        }

        $key  = hash('sha256', 'refund:' . get_current_user_id() . ':' . $header);
        $hash = IdempotencyStore::buildFingerprint('POST', '/minpin/v1/refunds', (string) json_encode(array_map(
            static fn (string $name): ?string => $request->get_param($name) === null ? null : (string) $request->get_param($name),
            ['payment_id', 'amount', 'reason', 'gateway_refund_id', 'keep_booking'],
        )));
        $claim = $this->idempotency->claim($key, $hash, IdempotencyStore::LEASE_SECONDS);
        if ($claim->kind === IdempotencyClaim::CONFLICT) {
            return ErrorFactory::idempotencyConflict();
        }
        if ($claim->kind === IdempotencyClaim::IN_PROGRESS) {
            return ErrorFactory::idempotencyInProgress();
        }
        if ($claim->kind === IdempotencyClaim::HIT) {
            $replay = new WP_REST_Response(json_decode((string) $claim->cachedBody, true) ?? [], (int) $claim->cachedStatus);
            $replay->header('Idempotency-Replayed', 'true');
            return $replay;
        }

        $response = $this->create($request);
        if ($response instanceof WP_Error) {
            // Safe to run again: after an unknown outcome the service continues the same refund.
            $this->idempotency->release($key, $hash);
        } else {
            $this->idempotency->finalize($key, $hash, $response->get_status(), (string) json_encode($response->get_data()), self::IDEMPOTENCY_TTL);
        }

        return $response;
    }

    private function create(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $paymentId      = (int) $request->get_param('payment_id');
        $amount         = (string) ($request->get_param('amount') ?? '');
        $reason         = (string) ($request->get_param('reason') ?? '');
        $gatewayRefundId = $request->get_param('gateway_refund_id') !== null
            ? (string) $request->get_param('gateway_refund_id')
            : null;

        // Load payment
        $paymentEntity = $this->paymentRepo->findById($paymentId);
        if ($paymentEntity === null) {
            return ErrorFactory::custom('minpin_payment_not_found', __('Payment not found.', 'minpin'), 404);
        }
        /** @var Payment $payment */
        $payment = $paymentEntity;

        // Resolve current user as the creator
        $createdBy = function_exists('get_current_user_id') ? (get_current_user_id() ?: null) : null;

        try {
            $refund = $this->issuanceService->issue(
                payment:         $payment,
                amount:          $amount,
                reason:          $reason,
                gatewayRefundId: $gatewayRefundId,
                gateway:         ($gatewayRefundId ?? '') === '' ? $this->gateways?->refunding($payment) : null,
                createdBy:       $createdBy,
                keepBooking:     (bool) $request->get_param('keep_booking'),
            );
        } catch (RefundInvalidAmountException $e) {
            return ErrorFactory::custom(
                'minpin_invalid_refund_amount',
                $e->getMessage(),
                400,
                ['amount' => $e->amount],
            );
        } catch (RefundPaymentNotCompletedException $e) {
            return ErrorFactory::custom(
                'minpin_refund_payment_not_completed',
                $e->getMessage(),
                422,
                ['payment_status' => $e->actualStatus],
            );
        } catch (RefundExceedsBalanceException $e) {
            return ErrorFactory::custom(
                'minpin_refund_exceeds_remaining',
                /* translators: %s: an amount without a currency. */
                sprintf(__('You can refund up to %s.', 'minpin'), $e->remaining),
                422,
                ['requested' => $e->requested, 'remaining' => $e->remaining],
            );
        } catch (RefundInProgressException $e) {
            return $this->refundInProgress($e);
        } catch (RefundGatewayFailedException $e) {
            return ErrorFactory::custom(
                'minpin_refund_gateway_failed',
                $e->outcomeUnknown
                    ? __('The payment service did not answer in time. The refund may have gone through: repeat it with the same amount to finish it, no money is sent twice.', 'minpin')
                    : __('The payment service refused the refund. No money was sent back.', 'minpin'),
                502,
                ['gateway_error' => $e->getMessage(), 'outcome_unknown' => $e->outcomeUnknown],
            );
        } catch (\Throwable $e) {
            Log::error('MinPin: a refund failed: ' . $e->getMessage());
            return ErrorFactory::custom(
                'minpin_refund_internal_error',
                __('Refund could not be processed.', 'minpin'),
                500,
            );
        }

        $context = (string) ($request->get_param('context') ?: 'edit');
        return new WP_REST_Response($this->serializer->toArray($refund, $context), 201);
    }

    // -----------------------------------------------------------------------
    // DELETE /refunds/{id} — void pending; 409 if completed
    // -----------------------------------------------------------------------

    public function delete_item($request): WP_REST_Response|WP_Error
    {
        $id     = (int) $request->get_param('id');
        $refund = $this->refundRepo->findById($id);

        if ($refund === null) {
            return $this->refundNotFound();
        }

        if ($refund->isCompleted()) {
            return ErrorFactory::custom(
                'minpin_refund_immutable',
                __('Completed refunds cannot be deleted — they are a permanent audit trail.', 'minpin'),
                409,
            );
        }

        // 'failed' covers both a gateway's refusal and a void by an admin.
        $payment = $this->paymentRepo->findById($refund->getPaymentId());
        if (!$payment instanceof Payment) {
            return ErrorFactory::custom('minpin_payment_not_found', __('Payment not found.', 'minpin'), 404);
        }
        try {
            $refund = $this->issuanceService->void($payment, $refund);
        } catch (RefundInProgressException $e) {
            return $this->refundInProgress($e);
        }

        $context = (string) ($request->get_param('context') ?: 'view');
        return new WP_REST_Response($this->serializer->toArray($refund, $context), 200);
    }

    // -----------------------------------------------------------------------
    // Schema
    // -----------------------------------------------------------------------

    public function get_item_schema(): array
    {
        return $this->serializer->schema();
    }

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    private function refundInProgress(RefundInProgressException $e): WP_Error
    {
        return ErrorFactory::custom('minpin_refund_in_progress', $e->getMessage(), 409, ['pending_amount' => $e->pendingAmount]);
    }

    /** The viewer's scope when it is restricted (no source = deny-all); null when unrestricted. */
    private function scoped(): ?BookingScope
    {
        $scope = $this->scope?->current() ?? BookingScope::denyAll();

        return $scope->isUnrestricted() ? null : $scope;
    }

    /**
     * Deny by default: no booking id or no booking repository means not visible. The scope
     * itself judges the booking, so an unscoped repository wired here cannot widen what the
     * viewer sees.
     */
    private function bookingIsVisible(BookingScope $scope, mixed $bookingId): bool
    {
        if ($bookingId === null || $this->bookings === null) {
            return false;
        }
        $booking = $this->bookings->findById((int) $bookingId);

        return $booking !== null && $scope->allowsBooking($booking);
    }

    private function emptyPage(): WP_REST_Response
    {
        $response = new WP_REST_Response([], 200);
        $response->header('X-WP-Total', '0');
        $response->header('X-WP-TotalPages', '0');

        return $response;
    }

    private function refundNotFound(): WP_Error
    {
        return ErrorFactory::custom('minpin_refund_not_found', __('Refund not found.', 'minpin'), 404);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildCriteria(WP_REST_Request $request): array
    {
        $criteria = [];

        if ($request->get_param('payment_id') !== null) {
            $criteria['payment_id'] = (int) $request->get_param('payment_id');
        }
        if ($request->get_param('booking_id') !== null) {
            $criteria['booking_id'] = (int) $request->get_param('booking_id');
        }
        if ($request->get_param('status') !== null) {
            $criteria['status'] = (string) $request->get_param('status');
        }
        if ($request->get_param('created_by') !== null) {
            $criteria['created_by'] = (int) $request->get_param('created_by');
        }
        if ($request->get_param('orderby') !== null) {
            $order = strtolower((string) ($request->get_param('order') ?? 'desc'));
            $criteria['orderby'] = (string) $request->get_param('orderby') . ' ' . $order;
        }

        $criteria['page']     = (int) ($request->get_param('page') ?? 1);
        $criteria['per_page'] = (int) ($request->get_param('per_page') ?? 10);

        return $criteria;
    }

    /** @return array<string, mixed> */
    private function collection_args(): array
    {
        return [
            'page'       => ['type' => 'integer', 'default' => 1,  'minimum' => 1],
            'per_page'   => ['type' => 'integer', 'default' => 10, 'minimum' => 1, 'maximum' => 100],
            'payment_id' => ['type' => 'integer'],
            'booking_id' => ['type' => 'integer'],
            'status'     => ['type' => 'string', 'enum' => ['pending', 'completed', 'failed']],
            'created_by' => ['type' => 'integer'],
            'orderby'    => ['type' => 'string', 'enum' => ['id', 'date_created_gmt', 'status', 'amount']],
            'order'      => ['type' => 'string', 'enum' => ['asc', 'desc']],
            'context'    => ['type' => 'string', 'enum' => ['view', 'edit', 'embed'], 'default' => 'view'],
        ];
    }

    /** @return array<string, mixed> */
    private function create_args(): array
    {
        return [
            'payment_id'       => ['type' => 'integer', 'required' => true],
            'amount'           => ['type' => 'string',  'required' => true],
            'reason'           => ['type' => 'string',  'default' => ''],
            'gateway_refund_id' => ['type' => 'string'],
            // Everything paid goes back, and the visit still takes place.
            'keep_booking'     => ['type' => 'boolean', 'default' => false],
            'context'          => ['type' => 'string', 'enum' => ['view', 'edit', 'embed'], 'default' => 'edit'],
        ];
    }
}
