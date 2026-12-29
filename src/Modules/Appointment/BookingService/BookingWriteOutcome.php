<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\BookingService;

use MinPin\Modules\Appointment\Entities\Booking;
use MinPin\Modules\Appointment\Entities\Reservation;
use MinPin\Modules\Appointment\Enums\BookingStatus;

/**
 * What the committed write hands to the post-commit steps of BookingWritePipeline
 * (events, idempotency finalize, response). Built as the last statement
 * inside the transaction callback; never built for a rolled-back write.
 */
final class BookingWriteOutcome
{
    /**
     * @param Booking       $booking             the booking as committed, re-read inside the
     *                                           transaction with its final reservations loaded
     * @param bool          $isNew               true when this write created the booking
     * @param ?BookingStatus $statusBefore       status before the write; null on create
     * @param Reservation[] $deletedReservations reservations deleted with suppressed events,
     *                                           whose reservation.deleted events fire after COMMIT
     * @param ?BookingBefore $before             the booking before the write; null on create
     */
    public function __construct(
        public readonly Booking $booking,
        public readonly bool $isNew,
        public readonly ?BookingStatus $statusBefore,
        public readonly array $deletedReservations,
        public readonly ?BookingBefore $before = null,
    ) {
    }
}
