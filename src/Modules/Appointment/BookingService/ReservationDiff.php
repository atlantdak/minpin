<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\BookingService;

use MinPin\Modules\Appointment\Entities\Reservation;

/**
 * Result of {@see ReservationDiffer::diff()}.
 *
 * @see /wp-content/plugins/minpin/docs/superpowers/plans/2026-04-18-phase-5b3a-3-booking-core.md §M5 Task 27
 */
final class ReservationDiff
{
    /**
     * Keys of $toCreate, $toUpdate and $unchanged: the 0-based position of the DTO in the request's
     * `reservations` ({@see ReservationDiffer::diff()}). A diff built for an update that sends no
     * `reservations` keys $unchanged by position in Booking::getReservations().
     *
     * @param array<int, array<string, mixed>> $toCreate  Incoming DTOs with no matching existing reservation.
     * @param array<int, array{existing: Reservation, incoming: array<string, mixed>}> $toUpdate  Pairs of existing entity + incoming DTO that differ.
     * @param Reservation[]                    $toDelete  Existing reservations absent from incoming payload (a list).
     * @param array<int, Reservation>          $unchanged Existing reservations whose payload is identical.
     */
    public function __construct(
        public readonly array $toCreate,
        public readonly array $toUpdate,
        public readonly array $toDelete,
        public readonly array $unchanged,
    ) {
    }
}
