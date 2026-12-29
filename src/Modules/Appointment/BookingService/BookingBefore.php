<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\BookingService;

use MinPin\Modules\Appointment\Entities\Booking;
use MinPin\Modules\Appointment\Entities\Reservation;
use MinPin\Modules\Appointment\Enums\BookingStatus;

/** What a booking was before a change, for listeners that tell people what is different. */
final class BookingBefore
{
    /** @param list<Reservation> $visits */
    private function __construct(
        public readonly BookingStatus $status,
        public readonly bool $awaitsPayment,
        public readonly string $customerName,
        public readonly array $visits,
    ) {
    }

    /** Call it before the first change: visits are copied, a write changes them in place. */
    public static function of(Booking $booking): self
    {
        return new self(
            $booking->getStatus(),
            $booking->getPaymentDueGmt() !== null,
            $booking->getCustomerName(),
            array_map(static fn (Reservation $visit): Reservation => clone $visit, array_values($booking->getReservations())),
        );
    }
}
