<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Payments;

use MinPin\Core\ActivityLog\ActivityLogger;
use MinPin\Core\ActivityLog\ActivityNote;
use MinPin\Core\Contracts\EventDispatcherInterface;
use MinPin\Core\Contracts\HoldsBookingLonger;
use MinPin\Core\Database\TransactionRunner;
use MinPin\Core\Enums\PaymentStatus;
use MinPin\Core\Log;
use MinPin\Core\Payments\GatewayRegistry;
use MinPin\Core\Payments\Payment;
use MinPin\Core\Payments\PaymentAggregationService;
use MinPin\Core\Payments\PaymentRepository;
use MinPin\Modules\Appointment\Entities\Cancellation;
use MinPin\Modules\Appointment\Enums\BookingStatus;
use MinPin\Modules\Appointment\Enums\CancelledBy;
use MinPin\Modules\Appointment\Enums\CancelReason;
use MinPin\Modules\Appointment\Repositories\BookingRepository;

/**
 * Releases the time of bookings nobody paid for. Runs from WP-Cron.
 *
 * No email goes out, payments are left alone (a late capture must still find them), and a
 * booking with any money on it is handed to staff instead of being cancelled.
 */
class UnpaidBookingExpiry
{
    public const HOOK     = 'minpin_expire_unpaid_bookings_cron';
    public const INTERVAL = 'minpin_every_5_minutes';

    private const BATCH = 50;

    /** A booking held longer comes up again this often: its payment may have failed meanwhile. */
    private const ASK_AGAIN_SECONDS = 1800;

    public function __construct(
        private readonly TransactionRunner $tx,
        private readonly BookingRepository $bookings,
        private readonly PaymentRepository $payments,
        private readonly PaymentAggregationService $aggregation,
        private readonly BookingPaymentConfirmation $confirmation,
        private readonly EventDispatcherInterface $events,
        private readonly ActivityLogger $log,
        private readonly GatewayRegistry $gateways,
    ) {
    }

    public function run(): void
    {
        foreach ($this->bookings->findPaymentOverdueIds(gmdate('Y-m-d H:i:s'), self::BATCH) as $id) {
            try {
                $this->tx->run(fn () => $this->settle($id));
            } catch (\Throwable $e) {
                // One stuck booking must not keep the others; the next run tries it again.
                Log::error(sprintf('MinPin: could not settle unpaid booking %d: %s', $id, $e->getMessage()));
            }
        }
    }

    private function settle(int $id): void
    {
        $booking = $this->bookings->lockById($id);
        $due     = $booking?->getPaymentDueGmt();
        if ($booking === null || !$booking->isPending() || $due === null || $due >= gmdate('Y-m-d H:i:s')) {
            return; // changed since the list was read
        }
        if ($this->confirmation->confirmIfPaid($id)) {
            return;
        }

        $money   = $this->aggregation->aggregate($id);
        $netPaid = bcadd($money->netPaid, $money->totalHeld, 2);
        if (bccomp($netPaid, '0', 2) > 0) {
            $booking->transitionTo(BookingStatus::OnHold);
            $this->bookings->save($booking, suppressEvents: true);
            $this->log->log(
                'booking',
                $id,
                'payment_partial_on_hold',
                new ActivityNote('payment_partial', [
                    'paid'     => $netPaid,
                    'required' => BookingPayability::required($booking)->getAmount(),
                    'currency' => $booking->getCurrency(),
                ]),
                moduleType: 'appointment',
            );
            return;
        }

        $payments = $this->payments->lockByBooking('appointment', $id);
        if (BookingPayability::freshAttemptSeconds($payments) > 0) {
            return; // the customer may be paying right now
        }
        $hold = $this->holdSeconds($payments);
        if ($hold > 0) {
            // The deadline moves on, so that held bookings do not fill every batch.
            $booking->setPaymentDueGmt(gmdate('Y-m-d H:i:s', time() + min($hold, self::ASK_AGAIN_SECONDS)));
            $this->bookings->save($booking, suppressEvents: true);
            return;
        }

        $booking->transitionTo(BookingStatus::Cancelled); // stamps date_cancelled_gmt
        $booking->setCancellation(new Cancellation(CancelledBy::System, reason: CancelReason::Unpaid));
        $this->bookings->save($booking, suppressEvents: true);
        $this->log->log(
            'booking',
            $id,
            'payment_expired',
            new ActivityNote('payment_expired'),
            oldValues: ['status' => BookingStatus::Pending->value],
            newValues: ['status' => BookingStatus::Cancelled->value],
            moduleType: 'appointment',
        );
        // Not booking.cancelled: that one emails the customer.
        $this->tx->afterCommit(fn () => $this->events->dispatch('booking.expired', (object) [
            'booking'    => $booking,
            'booking_id' => $id,
            'uid'        => $booking->getUid(),
        ]));
    }

    /**
     * How much longer the gateways of open payments ask to wait.
     *
     * @param iterable<Payment> $payments
     */
    private function holdSeconds(iterable $payments): int
    {
        $left = 0;
        foreach ($payments as $payment) {
            $gateway = $this->gateways->get($payment->getGateway());
            if ($gateway instanceof HoldsBookingLonger && in_array($payment->getStatus(), [PaymentStatus::Pending, PaymentStatus::Processing], true)) {
                $left = max($left, $gateway->holdSeconds($payment) - (BookingPayability::ageSeconds($payment) ?? PHP_INT_MAX));
            }
        }

        return $left;
    }
}
