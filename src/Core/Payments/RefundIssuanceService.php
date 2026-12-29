<?php

declare(strict_types=1);

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Messages for the log and for JSON answers, not HTML.

namespace MinPin\Core\Payments;

use MinPin\Core\ActivityLog\ActivityLogger;
use MinPin\Core\ActivityLog\ActivityNote;
use MinPin\Core\Contracts\DataStoreInterface;
use MinPin\Core\Contracts\EventDispatcherInterface;
use MinPin\Core\Contracts\PaymentGatewayInterface;
use MinPin\Core\ValueObjects\Money;
use MinPin\Modules\Appointment\Enums\BookingStatus;
use MinPin\Modules\Appointment\Repositories\BookingRepository;

/**
 * Issues refunds against completed payments; the money never goes back twice.
 *
 * Every write runs under the locks of spec D17 (booking → its payments), so parallel refunds see
 * each other: completed and pending refunds both reduce the refundable balance.
 *
 * A refund entered by hand is one transaction. A refund through a gateway is two, with the call
 * between them, never under a lock:
 *   1. The refund row is stored as pending and holds its part of the balance.
 *   2. The gateway gets the row's id as its idempotency key.
 *   3. The answer is stored. A definite refusal makes the row failed and frees the balance.
 *      An unknown outcome (timeout, lost connection) leaves it pending: the webhook settles it,
 *      or a repeated request with the same amount continues the same row.
 *
 * payment.refunded goes out once per refund: for one through a gateway when it is completed, here
 * or by PaymentService when the webhook does it; for one entered by hand when it is entered.
 */
class RefundIssuanceService
{
    /** Marks a pending row as sent to a gateway, unlike one an admin entered by hand. */
    private const VIA_GATEWAY = ['via' => 'gateway'];

    public function __construct(
        private readonly PaymentRepository     $paymentRepository,
        private readonly RefundRepository      $refundRepository,
        private readonly DataStoreInterface    $dataStore,
        private readonly ?EventDispatcherInterface $eventDispatcher = null,
        private readonly ?PaymentAggregationService $aggregationService = null,
        private readonly ?BookingRepository    $bookingRepository = null,
        private readonly ?ActivityLogger       $activityLogger = null,
    ) {}

    /**
     * Issue a refund for a payment.
     *
     * @param Payment            $payment           The completed payment to refund.
     * @param string             $amount            Decimal string amount (e.g. '30.00').
     * @param string             $reason            Human-readable reason.
     * @param ?string            $gatewayRefundId   Pre-supplied gateway ID for offline reconciliation.
     * @param ?PaymentGatewayInterface $gateway     Gateway instance; null → offline manual refund only.
     * @param ?int               $createdBy         WP user_id of the issuer (null = system/webhook).
     * @param bool               $keepBooking       The visit stays even when everything paid goes back.
     *
     * @return Refund  The persisted refund (status = pending or completed).
     *
     * @throws RefundExceedsBalanceException  If amount > refundable balance.
     * @throws RefundInvalidAmountException   If amount is non-positive or non-numeric.
     * @throws RefundPaymentNotCompletedException If payment is not in completed status.
     * @throws RefundInProgressException      If a gateway refund of another amount is unresolved.
     * @throws RefundGatewayFailedException   If gateway->refund() throws.
     */
    public function issue(
        Payment $payment,
        string $amount,
        string $reason = '',
        ?string $gatewayRefundId = null,
        ?PaymentGatewayInterface $gateway = null,
        ?int $createdBy = null,
        bool $keepBooking = false,
    ): Refund {
        if (preg_match('/^\d{1,10}(\.\d{1,2})?$/', $amount) !== 1 || bccomp($amount, '0', 2) <= 0) {
            throw RefundInvalidAmountException::nonPositive($amount);
        }

        $isManual = $gateway === null || ($gatewayRefundId ?? '') !== '';

        // Whether payment.refunded is due: the webhook announces the refunds it records or completes.
        $announce = false;

        /** @var Refund $refund */
        $refund = $this->dataStore->transaction(function () use (
            &$payment, &$announce, $amount, $reason, $gatewayRefundId, $isManual, $createdBy, $keepBooking
        ): Refund {
            $payment = $this->lock($payment);
            if ($payment->getStatus()->value !== 'completed') {
                throw RefundPaymentNotCompletedException::forStatus($payment->getStatus()->value);
            }

            if (($gatewayRefundId ?? '') !== '') {
                foreach ($this->refundRepository->findByPaymentId((int) $payment->getId()) as $known) {
                    if ($known->getGatewayRefundId() === $gatewayRefundId) {
                        return $known; // the webhook has recorded it already
                    }
                }
            }

            $unresolved = $this->unresolvedGatewayRefund((int) $payment->getId());
            if ($unresolved !== null && !$isManual) {
                if (bccomp($unresolved->getAmount()->getAmount(), $amount, 2) !== 0) {
                    throw new RefundInProgressException($unresolved->getAmount()->getAmount());
                }
                $unresolved->setKeepsBooking($keepBooking);
                $this->refundRepository->save($unresolved);
                return $unresolved;
            }

            $this->assertWithinBalance($payment, $amount);

            $refund = new Refund();
            $refund->setPaymentId((int) $payment->getId());
            $refund->setBookingId($payment->getModuleBookingId());
            $refund->setAmount(Money::from($amount, $payment->getAmount()->getCurrency()));
            $refund->setReason($reason);
            $refund->setCreatedBy($createdBy);
            $refund->setDateCreatedGmt(gmdate('Y-m-d H:i:s'));
            if (!$isManual) {
                $refund->setStatus('pending');
                $refund->setMetadata((string) json_encode(self::VIA_GATEWAY));
            } elseif (($gatewayRefundId ?? '') !== '') {
                // Reconciliation: the admin already made this refund at the gateway.
                $refund->setGatewayRefundId($gatewayRefundId);
                $refund->setStatus('completed');
                $refund->setDateCompletedGmt(gmdate('Y-m-d H:i:s'));
            } elseif (OfflinePayments::isOffline($payment)) {
                // Whoever took the money by hand gives it back by hand and writes it down: nobody else will confirm it.
                $refund->setStatus('completed');
                $refund->setDateCompletedGmt(gmdate('Y-m-d H:i:s'));
            } else {
                $refund->setStatus('pending');
            }
            $refund->setKeepsBooking($keepBooking);
            $this->refundRepository->save($refund);
            if ($refund->isCompleted()) {
                $this->writeDown($payment, $refund, $this->tryAutoRefundBooking($payment->getModuleBookingId()));
            }
            $announce = $isManual;

            return $refund;
        });

        if (!$isManual) {
            $refund = $this->sendToGateway($gateway, $payment, $refund, $announce);
        }

        // Emit domain events AFTER commit (side effects outside TX)
        if ($announce && $this->eventDispatcher !== null) {
            $ev = new \stdClass();
            $ev->refund  = $refund;
            $ev->payment = $payment;
            $this->eventDispatcher->dispatch('payment.refunded', $ev);
        }

        return $refund;
    }

    /**
     * Voids a pending refund entered by hand; the row stays as failed for the audit trail.
     *
     * @throws RefundInProgressException when the gateway may still move the money
     */
    public function void(Payment $payment, Refund $refund): Refund
    {
        return $this->dataStore->transaction(function () use ($payment, $refund): Refund {
            $this->lock($payment);
            $row = $this->refundRepository->findById((int) $refund->getId()) ?? $refund;
            if ($row->isCompleted() || self::isAtGateway($row)) {
                throw new RefundInProgressException($row->getAmount()->getAmount());
            }
            $row->setStatus('failed');
            $this->refundRepository->save($row);

            return $row;
        });
    }

    /** Whether the gateway may still move money for this pending row: it must not be voided. */
    public static function isAtGateway(Refund $refund): bool
    {
        if (!$refund->isPending()) {
            return false;
        }
        $metadata = json_decode((string) $refund->getMetadata(), true);

        return ($refund->getGatewayRefundId() ?? '') !== '' || ($metadata['via'] ?? null) === 'gateway';
    }

    // -----------------------------------------------------------------------
    // Private helpers
    // -----------------------------------------------------------------------

    private function sendToGateway(PaymentGatewayInterface $gateway, Payment $payment, Refund $refund, bool &$completed): Refund
    {
        try {
            $result = $gateway->refund($payment, $refund->getAmount(), $refund->getReason() ?: null, (int) $refund->getId());
        } catch (GatewayRejectedException $e) {
            $this->settle($payment, $refund, static function (Refund $row): void {
                $row->setStatus('failed');
            });
            throw RefundGatewayFailedException::fromThrowable($e);
        } catch (\Throwable $e) {
            throw RefundGatewayFailedException::fromThrowable($e, outcomeUnknown: true);
        }

        return $this->settle($payment, $refund, static function (Refund $row) use ($result, &$completed): void {
            $row->setGatewayRefundId($result->gatewayRefundId);
            $row->setStatus($result->status === 'completed' ? 'completed' : 'pending');
            $completed = $row->isCompleted();
            if ($row->isCompleted()) {
                $row->setDateCompletedGmt(gmdate('Y-m-d H:i:s'));
            }
            $keep = $row->keepsBooking();
            $row->setMetadata((string) json_encode(self::VIA_GATEWAY + $result->raw));
            $row->setKeepsBooking($keep);
        });
    }

    /**
     * Stores the gateway's answer, unless the webhook was faster.
     *
     * @param \Closure(Refund): void $change
     */
    private function settle(Payment $payment, Refund $refund, \Closure $change): Refund
    {
        return $this->dataStore->transaction(function () use ($payment, $refund, $change): Refund {
            $this->lock($payment);
            $row = $refund;
            foreach ($this->refundRepository->findByPaymentId((int) $payment->getId()) as $candidate) {
                if ($candidate->getId() === $refund->getId()) {
                    $row = $candidate;
                }
            }
            if (!$row->isPending() || ($row->getGatewayRefundId() ?? '') !== '') {
                return $row;
            }

            $change($row);
            $this->refundRepository->save($row);
            if ($row->isCompleted()) {
                $this->writeDown($payment, $row, $this->tryAutoRefundBooking($payment->getModuleBookingId()));
            }

            return $row;
        });
    }

    /** The history of the booking tells of the refund and of what it did to the booking. */
    private function writeDown(Payment $payment, Refund $refund, string $note): void
    {
        $this->activityLogger?->log(
            'booking',
            $payment->getModuleBookingId(),
            'payment_refunded',
            new ActivityNote($note, [
                'amount'  => $refund->getAmount()->format(),
                'payment' => (int) $payment->getId(),
            ]),
            moduleType: 'appointment',
        );
    }

    /** Locks the booking and its payments; returns this payment as it is now. */
    private function lock(Payment $payment): Payment
    {
        $this->bookingRepository?->lockById($payment->getModuleBookingId());
        $locked = $this->paymentRepository->lockByBooking($payment->getModuleType(), $payment->getModuleBookingId());

        return $locked[(int) $payment->getId()]
            ?? throw new \RuntimeException(sprintf('Payment row %d disappeared.', (int) $payment->getId()));
    }

    /** At most one exists per payment: a second one is refused while the first is unresolved. */
    private function unresolvedGatewayRefund(int $paymentId): ?Refund
    {
        foreach ($this->refundRepository->findByPaymentId($paymentId) as $refund) {
            if (self::isAtGateway($refund) && ($refund->getGatewayRefundId() ?? '') === '') {
                return $refund;
            }
        }

        return null;
    }

    /** Pending refunds count too: their money may already be on its way. */
    private function assertWithinBalance(Payment $payment, string $amount): void
    {
        $alreadyRefunded = $this->refundRepository->sumAmountByPaymentId((int) $payment->getId(), ['completed', 'pending']);
        $refundable      = bcsub($payment->getAmount()->getAmount(), $alreadyRefunded, 2);
        if (bccomp($amount, $refundable, 2) > 0) {
            throw RefundExceedsBalanceException::forAmounts($amount, $refundable);
        }
    }

    /**
     * Moves the booking to 'refunded' when everything paid went back. Called INSIDE the
     * transaction: a failed write rolls it back, and a repeat or the webhook finishes the refund.
     *
     * @return string the code of the ActivityNote that tells what happened
     */
    private function tryAutoRefundBooking(int $bookingId): string
    {
        if ($this->aggregationService === null || $this->bookingRepository === null || $bookingId <= 0) {
            return 'refund_issued';
        }
        if ($this->aggregationService->aggregate($bookingId)->status !== 'refunded') {
            return 'refund_issued';
        }

        $booking = $this->bookingRepository->lockById($bookingId);
        if ($booking === null || !$booking->getStatus()->canTransitionTo(BookingStatus::Refunded)) {
            return 'refund_issued';
        }
        if ($this->refundRepository->lastKeepsBooking($bookingId)) {
            return 'refund_kept_booking';
        }
        $booking->transitionTo(BookingStatus::Refunded);
        $this->bookingRepository->save($booking);

        return 'refund_closed_booking';
    }
}
