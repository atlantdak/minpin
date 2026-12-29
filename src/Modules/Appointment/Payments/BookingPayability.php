<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Payments;

use MinPin\Core\Enums\PaymentStatus;
use MinPin\Core\Payments\Payment;
use MinPin\Core\Payments\PaymentAggregationService;
use MinPin\Core\ValueObjects\Money;
use MinPin\Modules\Appointment\Entities\Booking;
use MinPin\Modules\Appointment\Entities\Reservation;
use MinPin\Modules\Appointment\Enums\BookingStatus;

/** Can this booking be paid online, and how much is left. Shared by the token and the intent. */
class BookingPayability
{
    /** An attempt younger than this blocks a new one: the customer may be paying right now. */
    public const FRESH_ATTEMPT_SECONDS = 1800;

    private const PAYABLE = [BookingStatus::Pending, BookingStatus::OnHold, BookingStatus::Confirmed];

    public function __construct(private readonly PaymentAggregationService $aggregation)
    {
    }

    /**
     * The sum to pay, null when the booking is not payable.
     *
     * @param bool $inFull the customer chose to pay the whole price at once, not the deposit
     */
    public function payableAmount(Booking $booking, bool $inFull = false): ?Money
    {
        if (!in_array($booking->getStatus(), self::PAYABLE, true)) {
            return null;
        }
        $due = $this->amountDue($booking, $inFull);

        return $due->isPositive() ? $due : null;
    }

    /**
     * What has to be paid online: a visit with a deposit asks for the deposit and leaves the rest to
     * be paid on site, a visit without one asks for its whole price. No deposits — the booking total.
     */
    public static function required(Booking $booking): Money
    {
        $total = $booking->getTotal();
        $sum   = '0';
        $some  = false;
        foreach ($booking->getReservations() as $visit) {
            $some = $some || $visit->getDepositAmount()->isPositive();
            $sum  = bcadd($sum, self::requiredFor($visit), 2);
        }

        return $some && bccomp($sum, $total->getAmount(), 2) < 0 ? Money::from($sum, $booking->getCurrency()) : $total;
    }

    /** The part of one visit in required(). */
    public static function requiredFor(Reservation $visit): string
    {
        $price   = $visit->getTotalPrice()->getAmount();
        $deposit = $visit->getDepositAmount()->getAmount();

        return bccomp($deposit, '0', 2) > 0 && bccomp($deposit, $price, 2) < 0 ? $deposit : $price;
    }

    /** required − (captured − refunded) − held on the card, never below zero. */
    public function amountDue(Booking $booking, bool $inFull = false): Money
    {
        $paid = $this->aggregation->aggregate((int) $booking->getId());
        $due  = bcsub(($inFull ? $booking->getTotal() : self::required($booking))->getAmount(), bcadd($paid->netPaid, $paid->totalHeld, 2), 2);

        return Money::from(bccomp($due, '0', 2) > 0 ? $due : '0', $booking->getCurrency());
    }

    /**
     * Seconds until the youngest open attempt stops blocking a new one; 0 when nothing blocks.
     *
     * @param iterable<Payment> $payments the booking's payments, read under lock
     */
    public static function freshAttemptSeconds(iterable $payments, ?int $now = null): int
    {
        $now ??= time();
        $left  = 0;
        foreach ($payments as $payment) {
            if (!in_array($payment->getStatus(), [PaymentStatus::Pending, PaymentStatus::Processing], true)) {
                continue;
            }
            $age = self::ageSeconds($payment, $now);
            if ($age !== null) {
                $left = max($left, self::FRESH_ATTEMPT_SECONDS - $age);
            }
        }

        return $left;
    }

    public static function ageSeconds(Payment $payment, ?int $now = null): ?int
    {
        $created = $payment->getDateCreatedGmt() !== null ? strtotime($payment->getDateCreatedGmt() . ' UTC') : false;

        return $created !== false ? ($now ?? time()) - $created : null;
    }
}
