<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Payments;

use MinPin\Core\ActivityLog\ActivityLogger;
use MinPin\Core\ActivityLog\ActivityNote;
use MinPin\Core\Contracts\EventDispatcherInterface;
use MinPin\Core\Database\TransactionRunner;
use MinPin\Core\Enums\PaymentStatus;
use MinPin\Core\Payments\OfflinePayments;
use MinPin\Core\Payments\Payment;
use MinPin\Core\Payments\PaymentAggregationService;
use MinPin\Core\Payments\PaymentEvent;
use MinPin\Core\Payments\PaymentRepository;
use MinPin\Core\Payments\RefundRepository;
use MinPin\Core\ValueObjects\Money;
use MinPin\Modules\Appointment\Entities\Booking;
use MinPin\Modules\Appointment\Enums\BookingStatus;
use MinPin\Modules\Appointment\Repositories\BookingRepository;
use MinPin\WordPress\Rest\ErrorFactory;
use WP_Error;

/**
 * Money staff received without the site: cash, a card terminal, a bank transfer.
 *
 * A record is never edited or deleted. A wrong one becomes cancelled and, when corrected, a new one
 * takes its place in the same transaction. Every write runs under the locks of spec D17.
 */
class ManualPayments
{
    public function __construct(
        private readonly TransactionRunner $tx,
        private readonly BookingRepository $bookings,
        private readonly PaymentRepository $payments,
        private readonly RefundRepository $refunds,
        private readonly PaymentAggregationService $aggregation,
        private readonly EventDispatcherInterface $events,
        private readonly ActivityLogger $log,
    ) {
    }

    /**
     * Announces payment.captured like a gateway does, so the booking is confirmed the same way.
     *
     * @param string   $method   one of OfflinePayments::RECORDED
     * @param string   $amount   decimal string, "40" or "40.50"
     * @param ?string  $paidAt   UTC, now by default
     * @param ?int     $replaces the wrong record this one corrects
     */
    public function record(int $bookingId, string $method, string $amount, ?string $paidAt = null, string $note = '', ?int $replaces = null): Payment|WP_Error
    {
        if (preg_match('/^\d{1,8}(\.\d{1,2})?$/D', $amount) !== 1 || bccomp($amount, '0', 2) <= 0) {
            return ErrorFactory::custom('minpin_invalid_payment_amount', __('Enter an amount greater than zero.', 'minpin'), 400);
        }

        return $this->tx->runUnlessError(function () use ($bookingId, $method, $amount, $paidAt, $note, $replaces): Payment|WP_Error {
            $booking = $this->bookings->lockById($bookingId);
            if ($booking === null) {
                return ErrorFactory::bookingNotFound();
            }
            if ($booking->isDraft()) {
                return ErrorFactory::custom('minpin_booking_not_payable', __('This booking cannot be paid.', 'minpin'), 409);
            }
            $all = $this->payments->lockByBooking('appointment', $bookingId);
            $old = null;
            if ($replaces !== null) {
                $old     = $all[$replaces] ?? null;
                $refused = $this->refuseCancelling($old);
                if ($refused !== null) {
                    return $refused;
                }
                $this->withdraw($old);
            }

            $left = bcsub($booking->getTotal()->getAmount(), $this->aggregation->aggregate($bookingId)->netPaid, 2);
            if (bccomp($amount, $left, 2) > 0) {
                return ErrorFactory::custom(
                    'minpin_payment_exceeds_due',
                    __('The amount is more than is left to pay.', 'minpin'),
                    422,
                    ['remaining' => bccomp($left, '0', 2) > 0 ? $left : '0.00'],
                );
            }

            // The payment the customer promised in the form is the one that has arrived.
            $promises = array_values(array_filter($all, OfflinePayments::isPromise(...)));
            $payment  = $promises[0] ?? $this->newPayment($booking);
            $from     = $payment->isNew() ? null : $payment->getStatus()->value;
            $payment->setGateway($method);
            $payment->setAmount(Money::from($amount, $booking->getCurrency()));
            $payment->setDescription($note);
            $payment->markRecorded($paidAt ?? gmdate('Y-m-d H:i:s'));
            $this->payments->save($payment);
            foreach (array_slice($promises, 1) as $other) {
                $other->transitionTo(PaymentStatus::Cancelled);
                $this->payments->save($other);
            }
            $event = $this->addEvent($payment, 'recorded', $from);

            $words = ['payment' => (int) $payment->getId(), 'amount' => $payment->getAmount()->format(), 'method' => $method];
            $this->tell($bookingId, $old === null
                ? new ActivityNote('payment_recorded', $words)
                : new ActivityNote('payment_corrected', ['old' => (int) $old->getId()] + $words));
            $this->forgetPaidDate($booking);

            $this->tx->afterCommit(fn () => $this->events->dispatch('payment.captured', (object) ['payment' => $payment, 'event' => $event]));

            return $payment;
        });
    }

    /** There was no such money. The booking keeps its status: what to do with it is up to staff. */
    public function cancel(int $paymentId): Payment|WP_Error
    {
        $known = $this->payments->findById($paymentId);
        if ($known === null || $known->getModuleType() !== 'appointment') {
            return self::notFound();
        }

        return $this->tx->runUnlessError(function () use ($known): Payment|WP_Error {
            $booking = $this->bookings->lockById($known->getModuleBookingId());
            $payment = $this->payments->lockByBooking('appointment', $known->getModuleBookingId())[(int) $known->getId()] ?? null;
            $refused = $this->refuseCancelling($payment);
            if ($refused !== null) {
                return $refused;
            }
            $this->withdraw($payment);
            $this->tell($payment->getModuleBookingId(), new ActivityNote('payment_record_cancelled', [
                'payment' => (int) $payment->getId(),
                'amount'  => $payment->getAmount()->format(),
            ]));
            if ($booking !== null) {
                $this->forgetPaidDate($booking);
            }

            return $payment;
        });
    }

    private function refuseCancelling(?Payment $payment): ?WP_Error
    {
        if ($payment === null) {
            return self::notFound();
        }
        if ($payment->getStatus() !== PaymentStatus::Completed || !OfflinePayments::isOffline($payment)) {
            return ErrorFactory::custom('minpin_payment_not_recorded_by_hand', __('Only a payment recorded by hand can be corrected.', 'minpin'), 409);
        }
        if (bccomp($this->refunds->sumAmountByPaymentId((int) $payment->getId()), '0', 2) > 0) {
            return ErrorFactory::custom('minpin_payment_has_refunds', __('Part of this payment was refunded, so it cannot be corrected.', 'minpin'), 409);
        }

        return null;
    }

    private function withdraw(Payment $payment): void
    {
        $payment->cancelRecord();
        $this->payments->save($payment);
        $this->addEvent($payment, 'record_cancelled', PaymentStatus::Completed->value);
    }

    private function newPayment(Booking $booking): Payment
    {
        $payment = new Payment();
        $payment->setModuleType('appointment');
        $payment->setModuleBookingId((int) $booking->getId());
        $payment->setCustomerId($booking->getCustomerId());

        return $payment;
    }

    /** What is left may no longer cover the deposit or the price; payment.captured sets the date again. */
    private function forgetPaidDate(Booking $booking): void
    {
        if ($booking->getDatePaidGmt() === null || $booking->getStatus() === BookingStatus::Refunded) {
            return;
        }
        $netPaid = $this->aggregation->aggregate((int) $booking->getId())->netPaid;
        if (bccomp($netPaid, BookingPayability::required($booking)->getAmount(), 2) < 0) {
            $booking->setDatePaidGmt(null);
            $this->bookings->save($booking, suppressEvents: true);
        }
    }

    private function addEvent(Payment $payment, string $type, ?string $from): PaymentEvent
    {
        $event = new PaymentEvent();
        $event->setPaymentId((int) $payment->getId());
        $event->setEventType($type);
        $event->setStatusFrom($from);
        $event->setStatusTo($payment->getStatus()->value);
        $event->setAmount($payment->getAmount()->getAmount());
        $this->payments->addEvent($event);

        return $event;
    }

    private function tell(int $bookingId, ActivityNote $note): void
    {
        $this->log->log('booking', $bookingId, $note->toArray()['code'], $note, moduleType: 'appointment', actorType: 'user');
    }

    private static function notFound(): WP_Error
    {
        return ErrorFactory::custom('minpin_payment_not_found', __('Payment not found.', 'minpin'), 404);
    }
}
