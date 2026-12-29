<?php
declare(strict_types=1);

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Messages for the log and for JSON answers, not HTML.
namespace MinPin\Core\Payments;

use MinPin\Core\ActivityLog\ActivityLogger;
use MinPin\Core\ActivityLog\ActivityNote;
use MinPin\Core\Contracts\CancelsAttempt;
use MinPin\Core\Contracts\DataStoreInterface;
use MinPin\Core\Contracts\EventDispatcherInterface;
use MinPin\Core\Enums\PaymentStatus;
use MinPin\Core\Exceptions\DomainException;
use MinPin\Core\Exceptions\DuplicateKeyException;
use MinPin\Core\Exceptions\EntityNotFoundException;
use MinPin\Core\Module\ModuleRegistry;
use MinPin\Core\ValueObjects\Money;
use MinPin\Modules\Appointment\BookingService\BookingFsmValidator;
use MinPin\Modules\Appointment\Enums\BookingStatus;
use MinPin\Modules\Appointment\Repositories\BookingRepository;

class PaymentService
{
    /** Declined cards of one attempt. A customer needs a few, a tester of stolen cards hundreds. */
    private const MAX_DECLINES = 5;

    /**
     * @param PaymentRepository        $paymentRepository
     * @param GatewayRegistry          $gatewayRegistry
     * @param ModuleRegistry           $moduleRegistry
     * @param DataStoreInterface|null  $dataStore         Required for recordEvent(); null in tests.
     * @param EventDispatcherInterface|null $eventDispatcher Required for recordEvent().
     * @param PaymentAggregationService|null $aggregationService Required for refund_completed auto-transition.
     * @param BookingRepository|null   $bookingRepository  Required for refund_completed auto-transition.
     * @param BookingFsmValidator      $bookingFsmValidator
     * @param RefundRepository|null    $refundRepository   Required to track refunds of gateways that send details.
     * @param ActivityLogger|null      $activityLogger     Tells staff about money that did not fit.
     */
    public function __construct(
        private PaymentRepository         $paymentRepository,
        private GatewayRegistry           $gatewayRegistry,
        private ModuleRegistry            $moduleRegistry,
        private ?DataStoreInterface       $dataStore          = null,
        private ?EventDispatcherInterface $eventDispatcher    = null,
        private ?PaymentAggregationService $aggregationService = null,
        private ?BookingRepository        $bookingRepository  = null,
        private BookingFsmValidator       $bookingFsmValidator = new BookingFsmValidator(),
        private ?RefundRepository         $refundRepository   = null,
        private ?ActivityLogger           $activityLogger     = null,
    ) {}

    /**
     * Create a new payment.
     *
     * @param array{
     *     module_type: string,
     *     module_booking_id: int,
     *     gateway: string,
     *     amount: string,
     *     currency: string,
     *     payment_type?: string,
     *     employee_id?: int,
     *     customer_id?: int,
     *     description?: string,
     *     metadata?: string,
     * } $args
     */
    public function createPayment(array $args): Payment
    {
        // Validate module exists and booking exists
        $module = $this->moduleRegistry->get($args['module_type']);
        if ($module === null) {
            throw new DomainException(sprintf('Unknown module type: %s', $args['module_type']));
        }

        if (!$module->bookingExists($args['module_booking_id'])) {
            throw new DomainException(sprintf(
                'Booking ID %d not found in module %s',
                $args['module_booking_id'],
                $args['module_type']
            ));
        }

        // Validate gateway exists
        $gateway = $this->gatewayRegistry->get($args['gateway']);
        if ($gateway === null) {
            throw new DomainException(sprintf('Unknown payment gateway: %s', $args['gateway']));
        }

        $payment = new Payment();
        $payment->setModuleType($args['module_type']);
        $payment->setModuleBookingId($args['module_booking_id']);
        $payment->setGateway($args['gateway']);
        $payment->setAmount(Money::from($args['amount'], $args['currency']));
        $payment->setPaymentType($args['payment_type'] ?? 'full');
        $payment->setEmployeeId($args['employee_id'] ?? null);
        $payment->setCustomerId($args['customer_id'] ?? null);
        $payment->setDescription($args['description'] ?? '');
        $payment->setMetadata($args['metadata'] ?? null);

        $this->paymentRepository->save($payment);

        return $payment;
    }

    /**
     * Complete a payment.
     */
    public function completePayment(int $paymentId, ?string $gatewayPaymentId = null): Payment
    {
        $entity = $this->paymentRepository->findById($paymentId);
        if ($entity === null) {
            throw EntityNotFoundException::forId('Payment', $paymentId);
        }

        /** @var Payment $payment */
        $payment = $entity;

        $previousStatus = $payment->getStatus()->value;

        if ($gatewayPaymentId !== null) {
            $payment->setGatewayPaymentId($gatewayPaymentId);
        }

        $payment->transitionTo(PaymentStatus::Completed);
        $this->paymentRepository->save($payment);

        // Log the completion event
        $event = new PaymentEvent();
        $event->setPaymentId($paymentId);
        $event->setEventType('completed');
        $event->setStatusFrom($previousStatus);
        $event->setStatusTo(PaymentStatus::Completed->value);
        $event->setAmount($payment->getAmount()->getAmount());
        $event->setGatewayEventId($gatewayPaymentId);
        $this->paymentRepository->addEvent($event);

        return $payment;
    }

    /**
     * Record a verified event of a payment gateway.
     *
     * One transaction, in the lock order of spec D17: booking → its payments → event row →
     * payment or refund. Repeated and out-of-order events are safe: gateway_event_id is unique,
     * and every state change is decided from the locked rows.
     *
     * Event kinds:
     *   payment_captured       → completed, even when the payment was closed on our side (F25)
     *                            A hold may be captured in part: the payment becomes that sum
     *   payment_authorized     → authorized: the money is held on the card and is not income
     *   payment_processing     → pending → processing
     *   payment_attempt_failed → counted: the customer may retry the same intent. After MAX_DECLINES
     *                            the payment is failed, and the attempt is closed at the gateway
     *   payment_failed         → pending/processing → failed
     *   payment_voided         → pending/processing → cancelled
     *   refund_completed | refund_pending | refund_failed → the refund row, then the booking
     *
     * When the gateway describes its object (PaymentEvent::getDetails()), gateway, mode, booking,
     * payee, amount and currency must match our payment. A mismatch changes nothing: it is recorded and
     * shown in the booking history. An event about a payment that is not ours is dropped.
     *
     * Domain events dispatched AFTER commit:
     *   payment.captured, payment.authorized, payment.failed, payment.voided, booking.refunded,
     *   payment.refunded (once per completed refund: only by the event that completed it)
     *
     * @throws \LogicException   if required dependencies (dataStore, eventDispatcher) are not injected.
     * @throws \RuntimeException if the referenced payment row does not exist.
     */
    public function recordEvent(PaymentEvent $event): void
    {
        if ($this->dataStore === null || $this->eventDispatcher === null) {
            throw new \LogicException(
                'PaymentService::recordEvent() requires dataStore and eventDispatcher. ' .
                'Inject them via the constructor to use this method.',
            );
        }

        // Read without a lock and outside the transaction, only to learn the booking.
        $payment = $this->findPaymentOf($event);
        if ($payment === null) {
            if ($event->getDetails() !== null) {
                return; // another site or product on the same gateway account
            }
            if ($event->getPaymentId() > 0 && $event->getKind() !== 'refund_completed') {
                throw new \RuntimeException(sprintf(
                    'PaymentService::recordEvent — payment row %d not found.',
                    $event->getPaymentId(),
                ));
            }
        }

        try {
            $domainEvents = $this->dataStore->transaction(
                fn (): array => $this->processEventInTransaction($event, $payment),
            );
        } catch (DuplicateKeyException) {
            $domainEvents = $this->replayOf($event);
        }

        // Dispatch domain events AFTER commit (outside the transaction).
        foreach ($domainEvents as [$name, $payload]) {
            $this->eventDispatcher->dispatch($name, $payload);
        }
        if ($event->getKind() === 'payment_attempt_failed' && $payment !== null) {
            $this->closeAfterDeclines((int) $payment->getId());
        }
    }

    /** Each further decline tries again, so a lost answer of the gateway does not leave the attempt open. */
    private function closeAfterDeclines(int $paymentId): void
    {
        $payment = $this->paymentRepository->findById($paymentId);
        if (!$payment instanceof Payment || $payment->getStatus() !== PaymentStatus::Failed || $payment->declines() < self::MAX_DECLINES) {
            return;
        }
        $gateway = $this->gatewayRegistry->get($payment->getGateway());
        if (!$gateway instanceof CancelsAttempt) {
            return;
        }
        try {
            $gateway->cancelAttempt($payment);
        } catch (\RuntimeException) {
            // Closed already, or the gateway is out of reach. The event itself is recorded: no error for the webhook.
        }
    }

    private function findPaymentOf(PaymentEvent $event): ?Payment
    {
        $details = $event->getDetails();
        $payment = $event->getPaymentId() > 0 ? $this->paymentRepository->findById($event->getPaymentId()) : null;
        if ($details === null) {
            return $payment;
        }

        // Ids repeat between sites that share a gateway account; the booking uid and the
        // gateway's own id do not.
        if ($payment !== null && $payment->getGateway() === $details->gateway) {
            $sameBooking = $details->bookingUid !== null && $details->bookingUid !== ''
                && $this->bookingUidOf($payment) === $details->bookingUid;
            if ($sameBooking || $payment->getGatewayPaymentId() === $details->gatewayPaymentId) {
                return $payment;
            }
        }

        return $this->paymentRepository->findByGatewayPaymentId($details->gateway, $details->gatewayPaymentId);
    }

    private function bookingUidOf(Payment $payment): ?string
    {
        $booking = $this->bookingRepository?->findById($payment->getModuleBookingId());

        return $booking?->getUid();
    }

    /**
     * The gateway repeats a delivery when our first answer was lost, perhaps before the listeners
     * ran. They are idempotent, so a capture or a hold is announced again.
     *
     * @return list<array{string, object}>
     */
    private function replayOf(PaymentEvent $event): array
    {
        $announced = ['payment_captured' => 'payment.captured', 'payment_authorized' => 'payment.authorized'][$event->getKind()] ?? null;
        if ($event->getDetails() === null || $announced === null) {
            return [];
        }
        $payment = $this->findPaymentOf($event);
        $status  = $announced === 'payment.captured' ? PaymentStatus::Completed : PaymentStatus::Authorized;

        return $payment !== null && $payment->getStatus() === $status
            ? [self::domainEvent($announced, $payment, $event)]
            : [];
    }

    /**
     * Runs inside the transaction.
     *
     * @return list<array{string, object}> [eventName, payload] pairs to dispatch after commit
     */
    private function processEventInTransaction(PaymentEvent $event, ?Payment $known): array
    {
        $kind    = $event->getKind();
        $payment = null;
        if ($known !== null) {
            $this->bookingRepository?->lockById($known->getModuleBookingId());
            $payment = $this->paymentRepository->lockByBooking(
                $known->getModuleType(),
                $known->getModuleBookingId(),
            )[(int) $known->getId()] ?? null;
            if ($payment === null) {
                throw new \RuntimeException(sprintf('Payment row %d disappeared.', (int) $known->getId()));
            }
            $event->setPaymentId((int) $payment->getId());

            $mismatch = $this->mismatchOf($event, $payment);
            if ($mismatch !== []) {
                $this->recordMismatch($event, $payment, $mismatch);
                return [];
            }
        }

        $event->setEventType($kind !== '' ? $kind : 'unknown');

        if ($payment !== null && str_starts_with($kind, 'payment_')) {
            return $this->processPaymentEvent($event, $payment);
        }

        // The row first: a repeated delivery stops here on the unique event id.
        $this->paymentRepository->addEvent($event);

        if (str_starts_with($kind, 'refund_')) {
            return $this->processRefundEvent($event, $payment);
        }

        return [];
    }

    /** @return list<array{string, object}> */
    private function processPaymentEvent(PaymentEvent $event, Payment $payment): array
    {
        $from   = $payment->getStatus();
        $target = match ($event->getKind()) {
            'payment_captured'   => PaymentStatus::Completed,
            'payment_processing' => PaymentStatus::Processing,
            'payment_failed'     => PaymentStatus::Failed,
            'payment_voided'     => PaymentStatus::Cancelled,
            default              => null,
        };

        $details = $event->getDetails();
        if ($event->getKind() === 'payment_attempt_failed') {
            $payment->countDecline($details?->gatewayPaymentId ?? '');
            if ($payment->declines() >= self::MAX_DECLINES) {
                $target = PaymentStatus::Failed;
            }
        }
        if ($target === PaymentStatus::Completed) {
            if ($from !== PaymentStatus::Completed && $payment->wasHeld() && $details?->amount !== null) {
                $payment->setAmount($details->amount); // the rest of the hold went back to the customer
            }
            $payment->markCaptured($details?->gatewayPaymentId ?? '');
            if (($details?->captureId ?? '') !== '') {
                $payment->addGatewayNotes(['capture_id' => $details->captureId]);
            }
        } elseif ($event->getKind() === 'payment_authorized') {
            $payment->markAuthorized($details?->gatewayPaymentId ?? '', $details?->heldUntil);
        } elseif ($target !== null && $from->canTransitionTo($target)) {
            $payment->transitionTo($target);
        }

        $event->setStatusFrom($from->value);
        $event->setStatusTo($payment->getStatus()->value);
        $this->paymentRepository->addEvent($event);
        if ($payment->hasChanges()) {
            $this->paymentRepository->save($payment);
        }

        return match ($event->getKind()) {
            'payment_captured' => [self::domainEvent('payment.captured', $payment, $event)],
            'payment_authorized' => $payment->getStatus() === PaymentStatus::Authorized ? [self::domainEvent('payment.authorized', $payment, $event)] : [],
            'payment_failed'   => [self::domainEvent('payment.failed', $payment, $event)],
            'payment_voided'   => [self::domainEvent('payment.voided', $payment, $event)],
            default            => [],
        };
    }

    /** @return list<array{string, object}> */
    private function processRefundEvent(PaymentEvent $event, ?Payment $payment): array
    {
        $details  = $event->getDetails();
        $finished = null;
        if ($details !== null && $payment !== null && $this->refundRepository !== null) {
            $completed = $this->applyRefundEvent($event, $details, $payment, $finished);
        } else {
            $completed = $event->getKind() === 'refund_completed';
            if ($completed && ($event->getGatewayEventId() ?? '') !== '') {
                // A gateway without details reports the refund id as the event id.
                $known = $this->refundRepository?->findAll(['gateway_refund_id' => $event->getGatewayEventId()])[0] ?? null;
                $this->dataStore->update(
                    'minpin_refunds',
                    ['status' => 'completed', 'date_completed_gmt' => gmdate('Y-m-d H:i:s')],
                    ['gateway_refund_id' => $event->getGatewayEventId()],
                );
                $finished = $known?->isCompleted() === false ? $this->refundRepository->findById((int) $known->getId()) : null;
            }
        }

        $announced = array_filter([$completed ? $this->tryAutoRefundBooking($event) : null]);
        $payment ??= $finished !== null ? $this->paymentRepository->findById($finished->getPaymentId()) : null;
        if ($finished !== null && $payment !== null) {
            // The same event, in the same shape, as RefundIssuanceService sends.
            $announced[] = ['payment.refunded', (object) ['refund' => $finished, 'payment' => $payment]];
        }

        return $announced;
    }

    /**
     * Brings our refund row in line with the gateway; a refund made in the gateway's own
     * dashboard gets a row of its own. Returns whether the refund is completed now.
     *
     * @param ?Refund $finished set when this very event completed the refund, not a repeated one
     */
    private function applyRefundEvent(PaymentEvent $event, GatewayEventDetails $details, Payment $payment, ?Refund &$finished): bool
    {
        $bookingId = $payment->getModuleBookingId();
        $status    = substr($event->getKind(), strlen('refund_'));
        $refund    = null;
        foreach ($this->refundRepository->findByPaymentId((int) $payment->getId()) as $candidate) {
            if (
                $candidate->getGatewayRefundId() === $details->gatewayRefundId
                || ($details->refundId !== null && $candidate->getId() === $details->refundId)
            ) {
                $refund = $candidate;
                break;
            }
        }

        if ($refund === null) {
            $refund = new Refund();
            $refund->setPaymentId((int) $payment->getId());
            $refund->setBookingId($bookingId);
            $refund->setAmount($details->amount ?? Money::zero($payment->getAmount()->getCurrency()));
            $refund->setReason(__('Refunded at the payment service', 'minpin'));
            $refund->setDateCreatedGmt(gmdate('Y-m-d H:i:s'));
            $this->activityLogger?->log(
                'booking',
                $bookingId,
                'payment_refunded_at_gateway',
                new ActivityNote('refunded_at_gateway', ['amount' => $refund->getAmount()->format(), 'gateway' => $details->gateway]),
                moduleType: 'appointment',
            );
        } elseif (
            // Events come in any order. Failed is the last word of the gateway, and after
            // completed only a failure is news. A failed row without a gateway id is our own guess.
            ($refund->isFailed() && $refund->getGatewayRefundId() !== null)
            || ($refund->isCompleted() && $status !== 'failed')
        ) {
            return $refund->isCompleted();
        }

        $refund->setGatewayRefundId($details->gatewayRefundId);
        $refund->setStatus($status);
        $refund->setDateCompletedGmt($status === 'completed' ? gmdate('Y-m-d H:i:s') : null);
        $this->refundRepository->save($refund);

        if ($status === 'failed') {
            $this->activityLogger?->log(
                'booking',
                $bookingId,
                'payment_refund_failed',
                new ActivityNote('refund_failed', ['amount' => $refund->getAmount()->format(), 'gateway' => $details->gateway]),
                moduleType: 'appointment',
            );
        }

        $finished = $refund->isCompleted() ? $refund : null;

        return $refund->isCompleted();
    }

    /** @return list<string> what in the event does not fit the locked payment */
    private function mismatchOf(PaymentEvent $event, Payment $payment): array
    {
        $details = $event->getDetails();
        if ($details === null) {
            return [];
        }
        $isRefund = str_starts_with($event->getKind(), 'refund_');
        $stored   = $payment->getGatewayPaymentId() ?? '';

        return array_keys(array_filter([
            'gateway'  => $details->gateway !== $payment->getGateway(),
            'mode'     => $details->mode !== $payment->getGatewayMode(),
            'payment'  => $stored !== '' && $stored !== $details->gatewayPaymentId,
            'booking'  => !$isRefund && $details->bookingUid !== $this->bookingUidOf($payment),
            'payee'    => $details->payee !== null && $details->payee !== $payment->getGatewayNote('payee'),
            'currency' => $details->amount?->getCurrency() !== $payment->getAmount()->getCurrency(),
            'amount'   => !self::amountFits($event->getKind(), $details->amount?->getAmount() ?? '0', $payment),
        ]));
    }

    /** A hold may be taken in part, never above it; every other sum is exact. */
    private static function amountFits(string $kind, string $amount, Payment $payment): bool
    {
        $isOpenHold = $payment->wasHeld() && $payment->getStatus() !== PaymentStatus::Completed;

        return match (true) {
            $kind === 'payment_captured' && $isOpenHold => bccomp($amount, '0', 2) > 0 && bccomp($amount, $payment->getAmount()->getAmount(), 2) <= 0,
            $kind === 'payment_captured'                => bccomp($amount, $payment->getAmount()->getAmount(), 2) === 0,
            $kind === 'payment_authorized'              => bccomp($amount, $payment->getGatewayNote('held_amount') ?? $payment->getAmount()->getAmount(), 2) === 0,
            default                                     => true,
        };
    }

    /** @param list<string> $fields */
    private function recordMismatch(PaymentEvent $event, Payment $payment, array $fields): void
    {
        $details = $event->getDetails();
        $event->setEventType('mismatch');
        $event->setMetadata((string) json_encode(
            ['mismatch' => $fields] + (array) json_decode((string) $event->getMetadata(), true),
        ));
        $this->paymentRepository->addEvent($event);
        $this->activityLogger?->log(
            'booking',
            $payment->getModuleBookingId(),
            'payment_mismatch',
            new ActivityNote('payment_mismatch', [
                'gateway' => $details->gateway,
                'event'   => $event->getKind(),
                'amount'  => $details->amount?->format() ?? '—',
                'payment' => (int) $payment->getId(),
                'fields'  => implode(', ', $fields),
            ]),
            moduleType: 'appointment',
        );
    }

    /** @return array{string, object} */
    private static function domainEvent(string $name, Payment $payment, PaymentEvent $event): array
    {
        $payload          = new \stdClass();
        $payload->payment = $payment;
        $payload->event   = $event;

        return [$name, $payload];
    }

    /**
     * Attempt to auto-transition a booking to Refunded after a refund_completed event.
     *
     * Uses PaymentAggregationService::aggregate() to derive the current payment
     * status. If the aggregate resolves to 'refunded', the booking FSM is checked
     * and — if the transition is valid — the booking is transitioned and saved.
     *
     * Eligible booking statuses (FSM): Confirmed, Completed, NoShow, Cancelled → Refunded.
     *
     * @return array{string, object}|null  Domain event to dispatch, or null.
     */
    private function tryAutoRefundBooking(PaymentEvent $event): ?array
    {
        if ($this->aggregationService === null || $this->bookingRepository === null) {
            // Dependencies not injected — skip auto-transition gracefully.
            return null;
        }

        $paymentId = $event->getPaymentId();
        if ($paymentId <= 0) {
            return null;
        }

        // Resolve booking from payment
        $paymentEntity = $this->paymentRepository->findById($paymentId);
        if ($paymentEntity === null) {
            return null;
        }

        /** @var Payment $paymentEntity */
        $bookingId = $paymentEntity->getModuleBookingId();
        if ($bookingId <= 0) {
            return null;
        }

        // Check aggregate payment status
        $aggregate = $this->aggregationService->aggregate($bookingId);
        if ($aggregate->status !== 'refunded') {
            return null;
        }

        // Load booking
        $bookingEntity = $this->bookingRepository->lockById($bookingId);
        if ($bookingEntity === null) {
            return null;
        }

        /** @var \MinPin\Modules\Appointment\Entities\Booking $booking */
        $booking = $bookingEntity;

        // Attempt FSM transition: only valid if the booking can go → Refunded
        if (!$booking->getStatus()->canTransitionTo(BookingStatus::Refunded)) {
            return null;
        }
        if ($this->refundRepository?->lastKeepsBooking($bookingId) === true) {
            return null;
        }

        // A failed write must roll the whole event back, so the gateway delivers it again (F38).
        $this->bookingFsmValidator->validateTransition($booking->getStatus(), BookingStatus::Refunded);
        $booking->transitionTo(BookingStatus::Refunded);
        $this->bookingRepository->save($booking);

        $ev = new \stdClass();
        $ev->booking = $booking;
        $ev->event   = $event;
        return ['booking.refunded', $ev];
    }
}
