<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Payments;

use MinPin\Core\ActivityLog\ActivityNote;
use MinPin\Core\ActivityLog\ActivityLogger;
use MinPin\Core\Contracts\ReportsGatewayMode;
use MinPin\Core\Customers\CustomerEraseService;
use MinPin\Core\Database\TransactionRunner;
use MinPin\Core\Enums\PaymentStatus;
use MinPin\Core\Exceptions\InvalidTransitionException;
use MinPin\Core\Log;
use MinPin\Core\Payments\OfflinePayments;
use MinPin\Core\Payments\Payment;
use MinPin\Core\Payments\PaymentRepository;
use MinPin\Core\Security\IdempotencyClaim;
use MinPin\Core\Security\IdempotencyStore;
use MinPin\Core\ValueObjects\Money;
use MinPin\Modules\Appointment\Payments\HeldPayments;
use MinPin\Modules\Appointment\Payments\ManualPayments;
use MinPin\Modules\Appointment\Repositories\BookingRepository;
use MinPin\Modules\Appointment\Repositories\PaymentListQuery;
use MinPin\Modules\Appointment\Scope\UnscopedSurfaceGate;
use MinPin\WordPress\Rest\CapChecker;
use MinPin\WordPress\Rest\ErrorFactory;
use MinPin\WordPress\Rest\SiteDay;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * API Payments controller — full CRUD with FSM enforcement.
 *
 * Routes (namespace minpin/v1):
 *   GET    /payments              — list with search, filters, a period and a sort
 *   GET    /payments/summary      — received, refunded and net of the period in each currency
 *   GET    /payments/export       — the same list as CSV, in portions
 *   GET    /payments/{id}         — single payment
 *   POST   /payments              — create payment row (admin-initiated; public flow uses /payments/intent)
 *   PUT    /payments/{id}         — status transition only (FSM enforced)
 *   DELETE /payments/{id}         — void (pending→cancelled); 409 if completed (use /refunds instead)
 *   POST   /payments/record       — money staff received without the site; `replaces` corrects a wrong record.
 *                                   Needs an Idempotency-Key: a second click gets the first answer.
 *   POST   /payments/{id}/capture — takes `amount` of the money held on the card; the rest goes back
 *   POST   /payments/{id}/release — gives the held money back
 *   POST   /payments/{id}/cancel-record — a record made by mistake; the row stays as cancelled
 *
 * Permission: writes need minpin_manage_payments. Reads also accept minpin_read_payments from a
 * viewer who sees every booking (accountant), without the edit context: it carries the raw
 * gateway response.
 *
 * Spec: B-2 design §1.2 (Payment FSM), plan §Task 54.
 *
 */
class PaymentsController extends WP_REST_Controller
{
    private const MANAGE_CAP = 'minpin_manage_payments';
    private const READ_CAP   = 'minpin_read_payments';
    private const READ_PII_CAP = 'minpin_read_customers_pii';
    private const IDEMPOTENCY_TTL = 86400;

    /** The request's single transaction owner. */
    private readonly TransactionRunner $tx;

    /**
     * @param ?TransactionRunner $tx Plugin::transactionRunner(); null only in unit tests
     *                               (falls back to a runner over $GLOBALS['wpdb']).
     */
    public function __construct(
        private readonly PaymentRepository $repo,
        private readonly PaymentsSerializer $serializer,
        private readonly CapChecker $capChecker,
        ?TransactionRunner $tx = null,
        /** Locks the booking before its payments. Null only in unit tests. */
        private readonly ?BookingRepository $bookings = null,
        private readonly ?ActivityLogger $log = null,
        /** Null only in unit tests that read no list. */
        private readonly ?PaymentListQuery $list = null,
        /** Null only in unit tests that record nothing. */
        private readonly ?ManualPayments $manual = null,
        private readonly ?IdempotencyStore $idempotency = null,
        /** Null only in unit tests that hold nothing. */
        private readonly ?HeldPayments $held = null,
    ) {
        $this->tx        = $tx ?? new TransactionRunner($GLOBALS['wpdb']);
        $this->namespace = 'minpin/v1';
        $this->rest_base = 'payments';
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
                'args'                => $this->create_args(),
            ],
        ]);

        foreach (['summary' => ['get_summary', []], 'export' => ['export_items', ['cursor' => ['type' => 'integer', 'minimum' => 1]]]] as $path => [$callback, $args]) {
            register_rest_route($this->namespace, '/' . $this->rest_base . '/' . $path, [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, $callback],
                'permission_callback' => [$this, 'permission_callback'],
                'args'                => $this->filter_args() + $args,
            ]);
        }

        register_rest_route($this->namespace, '/' . $this->rest_base . '/record', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'record_item'],
            'permission_callback' => [$this, 'permission_callback'],
            'args'                => $this->record_args(),
        ]);
        register_rest_route($this->namespace, '/' . $this->rest_base . '/(?P<id>[\d]+)/cancel-record', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'cancel_record'],
            'permission_callback' => [$this, 'permission_callback'],
            'args'                => ['id' => ['type' => 'integer', 'sanitize_callback' => 'absint']],
        ]);

        foreach (['capture' => ['capture_held', ['amount' => ['type' => 'string', 'required' => true]]], 'release' => ['release_held', []]] as $path => [$callback, $args]) {
            register_rest_route($this->namespace, '/' . $this->rest_base . '/(?P<id>[\d]+)/' . $path, [
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => [$this, $callback],
                'permission_callback' => [$this, 'permission_callback'],
                'args'                => ['id' => ['type' => 'integer', 'sanitize_callback' => 'absint']] + $args,
            ]);
        }

        register_rest_route($this->namespace, '/' . $this->rest_base . '/(?P<id>[\d]+)', [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'get_item'],
                'permission_callback' => [$this, 'permission_callback'],
                'args'                => ['id' => ['type' => 'integer', 'sanitize_callback' => 'absint']],
            ],
            [
                'methods'             => WP_REST_Server::EDITABLE,
                'callback'            => [$this, 'update_item'],
                'permission_callback' => [$this, 'permission_callback'],
                'args'                => $this->update_args(),
            ],
            [
                'methods'             => WP_REST_Server::DELETABLE,
                'callback'            => [$this, 'delete_item'],
                'permission_callback' => [$this, 'permission_callback'],
                'args'                => ['id' => ['type' => 'integer', 'sanitize_callback' => 'absint']],
            ],
        ]);
    }

    // -----------------------------------------------------------------------
    // Permission
    // -----------------------------------------------------------------------

    /**
     * @return bool|WP_Error
     */
    /**
     * @param WP_REST_Request $request
     * @return bool|WP_Error
     */
    public function permission_callback($request)
    {
        $gate = new UnscopedSurfaceGate($this->capChecker);
        if (!$this->capChecker->can(self::MANAGE_CAP)) {
            $isRead = strtoupper($request->get_method() ?: 'GET') === 'GET';
            if (
                $isRead
                && (string) $request->get_param('context') !== 'edit'
                && $this->capChecker->can(self::READ_CAP)
                && $gate->hasUnrestrictedBookingAuthority()
            ) {
                return true;
            }
            return ErrorFactory::insufficientCapability(self::MANAGE_CAP);
        }
        // Every payment on the site sits behind this capability: a scoped user is refused even
        // when a combined role or a per-user grant gave them it.
        return $gate->check() ?? true;
    }

    // -----------------------------------------------------------------------
    // GET /payments
    // -----------------------------------------------------------------------

    public function get_items($request): WP_REST_Response|WP_Error
    {
        $filters = $this->filters($request);
        $page    = max(1, (int) ($request->get_param('page') ?? 1));
        $perPage = max(1, min(100, (int) ($request->get_param('per_page') ?? 10)));
        $total   = $this->list()->count($filters);
        $rows    = $this->list()->page(
            $filters,
            (string) ($request->get_param('orderby') ?? 'date'),
            (string) ($request->get_param('order') ?? 'desc'),
            $perPage,
            ($page - 1) * $perPage,
        );

        $response = new WP_REST_Response($this->listed($rows, (string) ($request->get_param('context') ?: 'view')), 200);
        $response->header('X-WP-Total',      (string) $total);
        $response->header('X-WP-TotalPages', (string) (int) ceil($total / $perPage));

        return $response;
    }

    /** GET /payments/summary — the money of the chosen period by currency, and the methods to filter by. */
    public function get_summary($request): WP_REST_Response
    {
        return new WP_REST_Response([
            'totals'   => $this->list()->totals($this->filters($request)),
            'gateways' => $this->list()->gateways(),
        ], 200);
    }

    /** Payments read per export request: the memory of one request, whatever the size of the file. */
    private const EXPORT_PORTION = 500;

    /**
     * GET /payments/export — one portion of the CSV file, newest first; the same contract as
     * GET /bookings/export: repeat with `cursor` = `next_cursor` until it is null.
     */
    public function export_items($request): WP_REST_Response|WP_Error
    {
        $cursor  = $request->get_param('cursor');
        $cursor  = $cursor !== null && $cursor !== '' ? (int) $cursor : null;
        $filters = $this->filters($request) + ($cursor !== null ? ['before_id' => $cursor] : []);

        try {
            $items     = $this->listed($this->list()->page($filters, 'id', 'desc', self::EXPORT_PORTION), 'view');
            $formatter = new PaymentsCsvFormatter(wp_timezone_string(), $this->capChecker->can(self::READ_PII_CAP));

            return new WP_REST_Response([
                'csv'         => ($cursor === null ? $formatter->header() : '') . implode('', array_map($formatter->row(...), $items)),
                'count'       => count($items),
                'next_cursor' => count($items) === self::EXPORT_PORTION ? (int) end($items)['id'] : null,
            ], 200);
        } catch (\Throwable $e) {
            Log::error('MinPin payments export error: ' . $e->getMessage());

            return ErrorFactory::custom('minpin_export_failed', __('The payments could not be exported. Try again.', 'minpin'), 500);
        }
    }

    // -----------------------------------------------------------------------
    // GET /payments/{id}
    // -----------------------------------------------------------------------

    public function get_item($request): WP_REST_Response|WP_Error
    {
        $id      = (int) $request->get_param('id');
        $payment = $this->repo->findById($id);

        if ($payment === null) {
            return $this->paymentNotFound();
        }

        /** @var Payment $payment */
        $context = (string) ($request->get_param('context') ?: 'view');
        return new WP_REST_Response($this->serializer->toArray($payment, $context), 200);
    }

    // -----------------------------------------------------------------------
    // POST /payments
    // -----------------------------------------------------------------------

    public function create_item($request): WP_REST_Response|WP_Error
    {
        $bookingId  = $request->get_param('booking_id');
        $gateway    = $request->get_param('gateway');
        $amount     = $request->get_param('amount');
        $currency   = $request->get_param('currency');
        $moduleType = $request->get_param('module_type') ?? 'appointment';

        if (empty($bookingId) || empty($gateway) || empty($amount)) {
            return ErrorFactory::custom(
                'rest_missing_callback_param',
                'booking_id, gateway, and amount are required.',
                400,
            );
        }

        if (!OfflinePayments::has((string) $gateway)) {
            return self::madeByGateway();
        }

        $payment = new Payment();
        $payment->setModuleType((string) $moduleType);
        $payment->setModuleBookingId((int) $bookingId);
        $payment->setGateway((string) $gateway);

        if ($request->get_param('customer_id') !== null) {
            $payment->setCustomerId((int) $request->get_param('customer_id'));
        }
        if ($request->get_param('description') !== null) {
            $payment->setDescription((string) $request->get_param('description'));
        }

        $outcome = $this->tx->runUnlessError(function () use ($payment, $amount, $currency): ?WP_Error {
            $booking = null;
            if ($this->bookings !== null && $payment->getModuleType() === 'appointment') {
                $booking = $this->bookings->lockById($payment->getModuleBookingId());
                if ($booking === null) {
                    return ErrorFactory::bookingNotFound();
                }
                // Payments of a booking are added up: another currency would falsify the balance.
                if ($currency !== null && strtoupper((string) $currency) !== $booking->getCurrency()) {
                    /* translators: %s: currency code */
                    return ErrorFactory::custom('minpin_currency_mismatch', sprintf(__('This booking is priced in %s.', 'minpin'), $booking->getCurrency()), 400);
                }
            }
            $payment->setAmount(Money::from((string) $amount, $booking?->getCurrency() ?? (string) ($currency ?? 'USD')));
            $this->repo->save($payment);
            return null;
        });

        if ($outcome instanceof WP_Error) {
            return $outcome;
        }

        $context = (string) ($request->get_param('context') ?: 'edit');
        return new WP_REST_Response($this->serializer->toArray($payment, $context), 201);
    }

    // -----------------------------------------------------------------------
    // POST /payments/record, POST /payments/{id}/cancel-record
    // -----------------------------------------------------------------------

    public function record_item($request): WP_REST_Response|WP_Error
    {
        $header = (string) $request->get_header('Idempotency-Key');
        if ($header === '') {
            return ErrorFactory::custom('minpin_idempotency_key_required', 'Send an Idempotency-Key header.', 400);
        }
        $values = [];
        foreach (array_keys($this->record_args()) as $name) {
            $values[$name] = $request->get_param($name) === null ? null : (string) $request->get_param($name);
        }
        $key   = hash('sha256', 'payment-record:' . get_current_user_id() . ':' . $header);
        $hash  = IdempotencyStore::buildFingerprint('POST', '/minpin/v1/payments/record', (string) json_encode($values));
        $claim = $this->idempotency()->claim($key, $hash, IdempotencyStore::LEASE_SECONDS);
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

        try {
            $payment = $this->record($request);
        } catch (\Throwable $e) {
            $this->idempotency()->release($key, $hash); // rolled back
            throw $e;
        }
        if ($payment instanceof WP_Error) {
            $this->idempotency()->release($key, $hash);

            return $payment;
        }
        $body = $this->serializer->toArray($payment, 'view');
        $this->idempotency()->finalize($key, $hash, 201, (string) json_encode($body), self::IDEMPOTENCY_TTL);

        return new WP_REST_Response($body, 201);
    }

    private function record(WP_REST_Request $request): Payment|WP_Error
    {
        $day    = (string) $request->get_param('paid_on');
        $today  = (new \DateTimeImmutable('now', new \DateTimeZone(wp_timezone_string())))->format('Y-m-d');
        $paidAt = null;
        if ($day !== '' && $day !== $today) {
            $start = SiteDay::startGmt($day);
            if ($start === null || $day > $today) {
                return ErrorFactory::custom('minpin_invalid_payment_date', __('The date cannot be in the future.', 'minpin'), 400);
            }
            $paidAt = gmdate('Y-m-d H:i:s', (int) strtotime($start . ' UTC') + 12 * 3600); // the hour is not known
        }

        return $this->manual()->record(
            (int) $request->get_param('booking_id'),
            (string) $request->get_param('method'),
            (string) $request->get_param('amount'),
            $paidAt,
            sanitize_textarea_field((string) $request->get_param('note')),
            $request->get_param('replaces') !== null ? (int) $request->get_param('replaces') : null,
        );
    }

    public function cancel_record($request): WP_REST_Response|WP_Error
    {
        return $this->answered($this->manual()->cancel((int) $request->get_param('id')));
    }

    // -----------------------------------------------------------------------
    // POST /payments/{id}/capture, POST /payments/{id}/release
    // -----------------------------------------------------------------------

    public function capture_held($request): WP_REST_Response|WP_Error
    {
        return $this->answered($this->held()->capture((int) $request->get_param('id'), (string) $request->get_param('amount')));
    }

    public function release_held($request): WP_REST_Response|WP_Error
    {
        return $this->answered($this->held()->release((int) $request->get_param('id')));
    }

    private function answered(Payment|WP_Error $payment): WP_REST_Response|WP_Error
    {
        return $payment instanceof WP_Error ? $payment : new WP_REST_Response($this->serializer->toArray($payment, 'view'), 200);
    }

    // -----------------------------------------------------------------------
    // PUT /payments/{id}
    // -----------------------------------------------------------------------

    public function update_item($request): WP_REST_Response|WP_Error
    {
        $id      = (int) $request->get_param('id');
        $payment = $this->repo->findById($id);

        if ($payment === null) {
            return $this->paymentNotFound();
        }

        /** @var Payment $payment */

        $newStatus     = $request->get_param('status');
        $transactionId = $request->get_param('gateway_transaction_id');

        $outcome = $this->tx->runUnlessError(function () use (&$payment, $newStatus, $transactionId): ?WP_Error {
            $payment = $this->lock($payment);
            if ($payment === null) {
                return $this->paymentNotFound();
            }
            if ($newStatus !== null && $payment->getStatus() === PaymentStatus::Authorized) {
                return $this->isHeld();
            }
            if (!OfflinePayments::has($payment->getGateway()) && ($transactionId !== null || $newStatus === PaymentStatus::Completed->value)) {
                return self::madeByGateway();
            }
            if ($newStatus !== null) {
                try {
                    $target = PaymentStatus::from((string) $newStatus);
                    $payment->transitionTo($target);
                } catch (InvalidTransitionException) {
                    return ErrorFactory::invalidStatusTransition(
                        $payment->getStatus()->value,
                        (string) $newStatus,
                        array_map(fn(PaymentStatus $s) => $s->value, $payment->getStatus()->allowedTransitions()),
                    );
                } catch (\ValueError) {
                    return ErrorFactory::custom('minpin_invalid_status', 'Unknown payment status.', 400);
                }
            }

            // Allow gateway_transaction_id update (e.g. admin reconciliation)
            if ($transactionId !== null) {
                $payment->setGatewayPaymentId((string) $transactionId);
            }

            $this->repo->save($payment);

            return null;
        });

        if ($outcome instanceof WP_Error) {
            return $outcome;
        }

        $context = (string) ($request->get_param('context') ?: 'view');
        return new WP_REST_Response($this->serializer->toArray($payment, $context), 200);
    }

    /**
     * Refunds go to the payment service by its id of the payment. One written by hand could name a
     * payment of another shop on the same account, and MinPin would refund that.
     */
    private static function madeByGateway(): WP_Error
    {
        return ErrorFactory::custom('minpin_payment_made_by_gateway', 'Only the payment service itself reports its payments.', 400);
    }

    // -----------------------------------------------------------------------
    // DELETE /payments/{id} — void (soft)
    // -----------------------------------------------------------------------

    public function delete_item($request): WP_REST_Response|WP_Error
    {
        $id      = (int) $request->get_param('id');
        $payment = $this->repo->findById($id);

        if ($payment === null) {
            return $this->paymentNotFound();
        }

        /** @var Payment $payment */

        $outcome = $this->tx->runUnlessError(function () use (&$payment): ?WP_Error {
            $payment = $this->lock($payment);
            if ($payment === null) {
                return $this->paymentNotFound();
            }
            // Guard: completed payments cannot be voided — must go through /refunds
            if ($payment->getStatus() === PaymentStatus::Completed) {
                return ErrorFactory::custom(
                    'minpin_payment_cannot_void',
                    __('Completed payments cannot be voided. Issue a refund instead.', 'minpin'),
                    409,
                );
            }

            // Here it would only be forgotten, and the customer's money would stay blocked.
            if ($this->serializer->canSettleHold($payment)) {
                return $this->isHeld();
            }

            // Void = transition to Cancelled
            try {
                $payment->transitionTo(PaymentStatus::Cancelled);
            } catch (InvalidTransitionException) {
                return ErrorFactory::custom(
                    'minpin_payment_cannot_void',
                    /* translators: %s: payment status */
                    sprintf(__('Cannot void payment from status "%s".', 'minpin'), $payment->getStatus()->value),
                    409,
                );
            }

            $this->repo->save($payment);
            if (($payment->getGatewayPaymentId() ?? '') !== '') {
                $this->log?->log(
                    'booking',
                    $payment->getModuleBookingId(),
                    'payment_voided_here_only',
                    new ActivityNote('payment_voided_here', ['payment' => (int) $payment->getId(), 'gateway' => $payment->getGateway()]),
                    moduleType: $payment->getModuleType(),
                    actorType: 'user',
                );
            }

            return null;
        });

        if ($outcome instanceof WP_Error) {
            return $outcome;
        }

        $context = (string) ($request->get_param('context') ?: 'view');
        return new WP_REST_Response($this->serializer->toArray($payment, $context), 200);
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

    /** Booking, then its payments; the payment as it is now, null when it is gone. */
    private function lock(Payment $payment): ?Payment
    {
        $this->bookings?->lockById($payment->getModuleBookingId());

        return $this->repo->lockByBooking($payment->getModuleType(), $payment->getModuleBookingId())[(int) $payment->getId()] ?? null;
    }

    private function paymentNotFound(): WP_Error
    {
        return ErrorFactory::custom('minpin_payment_not_found', __('Payment not found.', 'minpin'), 404);
    }

    private function isHeld(): WP_Error
    {
        return ErrorFactory::custom('minpin_payment_is_held', __('The money is held on the card. Take it or release it.', 'minpin'), 409);
    }

    private function held(): HeldPayments
    {
        return $this->held ?? throw new \LogicException('PaymentsController was built without HeldPayments.');
    }

    private function manual(): ManualPayments
    {
        return $this->manual ?? throw new \LogicException('PaymentsController was built without ManualPayments.');
    }

    private function idempotency(): IdempotencyStore
    {
        return $this->idempotency ?? throw new \LogicException('PaymentsController was built without its idempotency store.');
    }

    private function list(): PaymentListQuery
    {
        return $this->list ?? throw new \LogicException('PaymentsController was built without its list.');
    }

    /**
     * What a list shows of each payment besides the payment itself.
     *
     * @param list<array<string, mixed>> $rows PaymentListQuery::page()
     * @return list<array<string, mixed>>
     */
    private function listed(array $rows, string $context): array
    {
        $contacts = $this->capChecker->can(self::READ_PII_CAP);

        return array_map(function (array $row) use ($context, $contacts): array {
            $customer = ['name' => CustomerEraseService::shownName(trim((string) $row['customer_name']))];
            if ($contacts) {
                $customer += [
                    'email' => ($row['customer_email'] ?? '') ?: null,
                    'phone' => ($row['customer_phone'] ?? '') ?: null,
                ];
            }

            return $this->serializer->toArray(Payment::fromRow($row), $context) + [
                'refunded'       => bcadd((string) $row['refunded'], '0', 2),
                'customer'       => $customer,
                'is_test'        => ($row['gateway_mode'] ?? '') === ReportsGatewayMode::TEST,
                // The booking may have been deleted for good since.
                'booking_exists' => ($row['found_booking_id'] ?? null) !== null,
            ];
        }, $rows);
    }

    /** @return array<string, int|string|bool> PaymentListQuery filters */
    private function filters(WP_REST_Request $request): array
    {
        $out = [];
        foreach (['booking_id', 'customer_id'] as $name) {
            if ($request->get_param($name) !== null) {
                $out[$name] = (int) $request->get_param($name);
            }
        }
        foreach (['module_type', 'status', 'gateway', 'search'] as $name) {
            if ((string) $request->get_param($name) !== '') {
                $out[$name] = (string) $request->get_param($name);
            }
        }
        $out += array_filter([
            'from_gmt'   => SiteDay::startGmt($request->get_param('from')),
            'before_gmt' => SiteDay::startGmt($request->get_param('to'), 1),
        ]);

        return $out + ['search_contacts' => $this->capChecker->can(self::READ_PII_CAP)];
    }

    /** @return array<string, mixed> */
    private function filter_args(): array
    {
        return [
            'booking_id'  => ['type' => 'integer'],
            'customer_id' => ['type' => 'integer'],
            'gateway'     => ['type' => 'string'],
            'module_type' => ['type' => 'string'],
            'status'      => ['type' => 'string', 'enum' => PaymentStatus::schema()],
            'search'      => ['type' => 'string', 'maxLength' => 200],
            // Whole days in the site's time zone, both included: when the money arrived, else when the payment started.
            'from'        => ['type' => 'string', 'pattern' => SiteDay::PATTERN],
            'to'          => ['type' => 'string', 'pattern' => SiteDay::PATTERN],
        ];
    }

    /** @return array<string, mixed> */
    private function collection_args(): array
    {
        return $this->filter_args() + [
            'page'     => ['type' => 'integer', 'default' => 1,  'minimum' => 1],
            'per_page' => ['type' => 'integer', 'default' => 10, 'minimum' => 1, 'maximum' => 100],
            'orderby'  => ['type' => 'string', 'enum' => PaymentListQuery::sorts(), 'default' => 'date'],
            'order'    => ['type' => 'string', 'enum' => ['asc', 'desc'], 'default' => 'desc'],
            'context'  => ['type' => 'string', 'enum' => ['view', 'edit', 'embed'], 'default' => 'view'],
        ];
    }

    /** @return array<string, mixed> */
    private function create_args(): array
    {
        return [
            'booking_id'  => ['type' => 'integer', 'required' => true],
            'gateway'     => ['type' => 'string',  'required' => true],
            'amount'      => ['type' => 'string',  'required' => true],
            'currency'    => ['type' => 'string',  'description' => "The booking's own currency; default and only accepted value."],
            'module_type' => ['type' => 'string',  'default' => 'appointment'],
            'customer_id' => ['type' => 'integer'],
            'description' => ['type' => 'string'],
            'context'     => ['type' => 'string',  'enum' => ['view', 'edit', 'embed'], 'default' => 'edit'],
        ];
    }

    /** @return array<string, mixed> */
    private function record_args(): array
    {
        return [
            'booking_id' => ['type' => 'integer', 'required' => true],
            'amount'     => ['type' => 'string', 'required' => true, 'description' => 'Decimal string in the currency of the booking, at most what is left to pay.'],
            'method'     => ['type' => 'string', 'required' => true, 'enum' => OfflinePayments::RECORDED],
            'paid_on'    => ['type' => 'string', 'pattern' => SiteDay::PATTERN, 'description' => 'Day in the time zone of the site; today by default.'],
            'note'       => ['type' => 'string', 'maxLength' => 500, 'description' => 'For staff only.'],
            'replaces'   => ['type' => 'integer', 'description' => 'The wrong record this one corrects.'],
        ];
    }

    /** @return array<string, mixed> */
    private function update_args(): array
    {
        return [
            'id'                     => ['type' => 'integer', 'sanitize_callback' => 'absint'],
            'status'                 => ['type' => 'string',  'enum' => ['pending', 'processing', 'completed', 'failed', 'cancelled']],
            'gateway_transaction_id' => ['type' => 'string'],
            'context'                => ['type' => 'string',  'enum' => ['view', 'edit', 'embed'], 'default' => 'view'],
        ];
    }
}
