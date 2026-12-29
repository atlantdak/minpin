<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Payments;

use MinPin\Core\ActivityLog\ActivityLogger;
use MinPin\Core\ActivityLog\ActivityNote;
use MinPin\Core\Contracts\EventDispatcherInterface;
use MinPin\Core\Database\TransactionRunner;
use MinPin\Core\Enums\PaymentStatus;
use MinPin\Core\Log;
use MinPin\Core\Payments\OfflinePayments;
use MinPin\Core\Payments\Payment;
use MinPin\Core\Payments\PaymentAggregationService;
use MinPin\Core\Payments\PaymentRepository;
use MinPin\Modules\Appointment\BookingService\BookingBefore;
use MinPin\Modules\Appointment\Entities\Booking;
use MinPin\Modules\Appointment\Enums\BookingStatus;
use MinPin\Modules\Appointment\Repositories\BookingRepository;
use MinPin\Modules\Appointment\Repositories\CouponRepository;

/**
 * Confirms a booking once the money for it is captured, held on the card or recorded by staff. The only
 * path by which a payment changes a booking; safe to repeat.
 *
 * Works under the locks of spec D17 (booking → payments → coupon) and never brings a closed
 * booking back: a payment for one is only reported to staff. Nothing is refunded automatically.
 */
class BookingPaymentConfirmation
{
    public function __construct(
        private readonly TransactionRunner $tx,
        private readonly BookingRepository $bookings,
        private readonly PaymentRepository $payments,
        private readonly PaymentAggregationService $aggregation,
        private readonly CouponRepository $coupons,
        private readonly EventDispatcherInterface $events,
        private readonly ActivityLogger $log,
    ) {
    }

    /**
     * @param ?int $paymentId the payment just captured or held; staff notices name it
     * @return bool whether all that had to be paid online is paid or held: the deposit, or the total
     */
    public function confirmIfPaid(int $bookingId, ?int $paymentId = null): bool
    {
        return $this->tx->run(function () use ($bookingId, $paymentId): bool {
            $booking = $this->bookings->lockById($bookingId);
            if ($booking === null) {
                return false;
            }
            $payments = $this->payments->lockByBooking('appointment', $bookingId);
            $money    = $this->aggregation->aggregate($bookingId);
            $netPaid  = $money->netPaid;
            $secured  = bcadd($netPaid, $money->totalHeld, 2);
            if (bccomp($secured, '0', 2) <= 0) {
                return false;
            }

            $captured = $paymentId !== null ? $payments[$paymentId] ?? null : null;
            if (in_array($booking->getStatus(), [BookingStatus::Cancelled, BookingStatus::Failed, BookingStatus::Refunded], true)) {
                // date_paid_gmt set: the booking was paid while open, this is a repeated event.
                // Nor when staff has just taken money that was held: they know.
                $isHold = $captured?->getStatus() === PaymentStatus::Authorized;
                $isNews = $captured !== null && $booking->getDatePaidGmt() === null && ($isHold || !$captured->wasHeld());
                if ($isNews) {
                    $this->tellStaffOnce($bookingId, (int) $paymentId, 'payment_for_closed_booking', new ActivityNote($isHold ? 'payment_hold_for_closed' : 'payment_for_closed', [
                        'payment' => (int) $paymentId,
                        'amount'  => $captured->getAmount()->format(),
                        'status'  => $booking->getStatus()->value,
                    ]));
                }
                return false;
            }

            $total = $booking->getTotal()->getAmount();
            if ($captured !== null && bccomp($netPaid, $total, 2) > 0) {
                $this->tellStaffOnce($bookingId, (int) $paymentId, 'payment_exceeds_total', new ActivityNote('payment_exceeds_total', [
                    'paid'     => $netPaid,
                    'total'    => $total,
                    'currency' => $booking->getCurrency(),
                ]));
            }
            $required = BookingPayability::required($booking)->getAmount();
            if (bccomp($secured, $required, 2) < 0 || $booking->isDraft()) {
                return false;
            }

            $this->dropPromises($payments);
            $this->settle($booking, isHeld: bccomp($netPaid, $required, 2) < 0);

            return true;
        });
    }

    /**
     * The customer had promised to pay on site or by transfer, but the money came another way.
     *
     * @param array<int, Payment> $payments
     */
    private function dropPromises(array $payments): void
    {
        foreach ($payments as $payment) {
            if (OfflinePayments::isPromise($payment)) {
                $payment->transitionTo(PaymentStatus::Cancelled);
                $this->payments->save($payment);
            }
        }
    }

    /** @param bool $isHeld the money is only held on the card: the booking is certain, but not paid */
    private function settle(Booking $booking, bool $isHeld): void
    {
        $from   = $booking->getStatus();
        $before = BookingBefore::of($booking);
        if (!$isHeld && $booking->getDatePaidGmt() === null) {
            $booking->setDatePaidGmt(gmdate('Y-m-d H:i:s'));
        }
        $confirms = in_array($from, [BookingStatus::Pending, BookingStatus::OnHold], true);
        if ($confirms) {
            $booking->transitionTo(BookingStatus::Confirmed); // clears payment_due_gmt
            $this->countCoupon($booking);
        }
        $this->bookings->save($booking, suppressEvents: true);
        if (!$confirms) {
            return;
        }

        $this->log->log(
            entityType: 'booking',
            entityId: (int) $booking->getId(),
            action: $isHeld ? 'payment_hold_confirmed_booking' : 'payment_confirmed_booking',
            description: new ActivityNote($isHeld ? 'payment_hold_confirmed_booking' : 'payment_confirmed_booking'),
            oldValues: ['status' => $from->value],
            newValues: ['status' => $booking->getStatus()->value],
            moduleType: 'appointment',
        );
        $this->announceAfterCommit($booking, $before, $isHeld);
    }

    /**
     * Once per booking; the discount stands even at the limit. A booking counts its coupon
     * when it is made, so this is for one that was made before that.
     */
    private function countCoupon(Booking $booking): void
    {
        $coupon = $booking->getCouponId() !== null ? $this->coupons->findById($booking->getCouponId()) : null;
        if ($coupon === null || $booking->getCouponUsageCountedId() === $coupon->id) {
            return;
        }
        if (!$this->coupons->incrementUsage($coupon, evenOverLimit: true)) {
            $this->log->log(
                entityType: 'booking',
                entityId: (int) $booking->getId(),
                action: 'coupon_limit_exceeded',
                description: new ActivityNote('coupon_over_limit', ['coupon' => $coupon->code]),
                moduleType: 'appointment',
            );
        }
        $booking->setCouponUsageCountedId($coupon->id);
    }

    /** The same events, in the same shape, as BookingWritePipeline sends on a confirmation. */
    private function announceAfterCommit(Booking $booking, BookingBefore $before, bool $isHeld): void
    {
        $this->tx->afterCommit(function () use ($booking, $before, $isHeld): void {
            try {
                $this->events->dispatch('booking.status_changed', (object) [
                    'booking' => $booking,
                    'from'    => $before->status->value,
                    'to'      => $booking->getStatus()->value,
                    'before'  => $before,
                    'money_held' => $isHeld,
                ]);
                $this->events->dispatch('booking.confirmed', (object) [
                    'booking'     => $booking,
                    'booking_id'  => $booking->getId(),
                    'uid'         => $booking->getUid(),
                    'customer_id' => $booking->getCustomerId(),
                    'money_held'  => $isHeld,
                ]);
            } catch (\Throwable $e) {
                // The booking is confirmed; a broken email must not make the gateway repeat the event.
                Log::error('MinPin: a listener failed after a paid booking was confirmed: ' . $e->getMessage());
            }
        });
    }

    /** The booking row is locked, so two deliveries of one event cannot both pass the check. */
    private function tellStaffOnce(int $bookingId, int $paymentId, string $action, ActivityNote $note): void
    {
        foreach ($this->log->getLogsFor('booking', $bookingId, 500) as $entry) {
            $values = json_decode((string) ($entry['new_values'] ?? ''), true);
            if (($entry['action'] ?? null) === $action && ($values['payment_id'] ?? null) === $paymentId) {
                return;
            }
        }
        $this->log->log(
            entityType: 'booking',
            entityId: $bookingId,
            action: $action,
            description: $note,
            newValues: ['payment_id' => $paymentId],
            moduleType: 'appointment',
        );
    }
}
