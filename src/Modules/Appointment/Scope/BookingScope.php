<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Scope;

use MinPin\Modules\Appointment\Entities\Booking;
use MinPin\Modules\Appointment\Entities\Reservation;

/**
 * Which bookings a viewer may see and change (capability spec D2, D5).
 *
 * Capabilities answer "may they"; this answers "which rows". A booking is in scope when at
 * least one of its reservations is: rule (a) the reservation's employee is the viewer's
 * linked employee, rule (b) its location is one the employee works at (schedule-derived).
 * The rules are OR-ed; with neither, nothing matches. Deny by default: every
 * SQL fragment for "nothing" is `1 = 0`, never a dropped clause.
 */
final class BookingScope
{
    public const CAP_OWN = 'minpin_read_own_bookings';
    public const CAP_LOCATION = 'minpin_read_location_bookings';

    /** @param list<int> $locationIds */
    private function __construct(
        private readonly bool $unrestricted,
        private readonly ?int $linkedEmployeeId,
        private readonly bool $ownRule,
        private readonly array $locationIds,
    ) {
    }

    public static function unrestricted(): self
    {
        return new self(true, null, false, []);
    }

    public static function denyAll(): self
    {
        return new self(false, null, false, []);
    }

    /** @param int[] $locationIds */
    public static function forEmployee(int $employeeId, bool $ownRule, array $locationIds): self
    {
        if ($employeeId <= 0) {
            return self::denyAll();
        }
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $locationIds),
            static fn (int $id): bool => $id > 0,
        )));
        sort($ids);

        return new self(false, $employeeId, $ownRule, $ids);
    }

    public function isUnrestricted(): bool
    {
        return $this->unrestricted;
    }

    /** True when no booking can match — the fail-closed answer. */
    public function matchesNoBookings(): bool
    {
        return !$this->unrestricted && !($this->ownRule && $this->linkedEmployeeId !== null) && $this->locationIds === [];
    }

    /** The employee the viewer is linked to (own schedule, own record); null when unrestricted or unlinked. */
    public function linkedEmployeeId(): ?int
    {
        return $this->linkedEmployeeId;
    }

    /**
     * The locations the location rule opens, sorted; empty when it opens none and for an
     * unrestricted scope. Employees, schedules and customers of a branch are narrowed by them.
     *
     * @return list<int>
     */
    public function locationIds(): array
    {
        return $this->locationIds;
    }

    public function allowsReservation(int $employeeId, ?int $locationId): bool
    {
        if ($this->unrestricted) {
            return true;
        }
        if ($this->ownRule && $this->linkedEmployeeId !== null && $employeeId === $this->linkedEmployeeId) {
            return true;
        }
        return $locationId !== null && in_array($locationId, $this->locationIds, true);
    }

    /** @param iterable<Reservation> $reservations */
    public function allowsAnyReservation(iterable $reservations): bool
    {
        if ($this->unrestricted) {
            return true;
        }
        foreach ($reservations as $reservation) {
            if ($this->allowsReservation($reservation->getEmployeeId(), $reservation->getLocationId())) {
                return true;
            }
        }
        return false;
    }

    public function allowsBooking(Booking $booking): bool
    {
        return $this->unrestricted || $this->allowsAnyReservation($booking->getReservations());
    }

    /**
     * WHERE fragment over minpin_bookings.<id>: two independent IN-subqueries, OR-ed.
     * Never one subquery with a cross-column OR — that loses the employee_id / location_id
     * indexes and full-scans minpin_reservations on every list request.
     *
     * @param string $idColumn may carry a table alias: "b.id"
     * @return array{0: string, 1: list<int>}
     */
    public function bookingCondition(string $reservationsTable, string $idColumn = 'id'): array
    {
        if ($this->unrestricted) {
            return ['1 = 1', []];
        }
        $idColumn = str_replace('.', '`.`', $idColumn);
        $parts = [];
        $args  = [];
        if ($this->ownRule && $this->linkedEmployeeId !== null) {
            $parts[] = "`{$idColumn}` IN (SELECT DISTINCT booking_id FROM `{$reservationsTable}` WHERE employee_id = %d)";
            $args[]  = $this->linkedEmployeeId;
        }
        if ($this->locationIds !== []) {
            $ph      = implode(', ', array_fill(0, count($this->locationIds), '%d'));
            $parts[] = "`{$idColumn}` IN (SELECT DISTINCT booking_id FROM `{$reservationsTable}` WHERE location_id IN ({$ph}))";
            $args    = array_merge($args, $this->locationIds);
        }

        return $parts === [] ? ['1 = 0', []] : ['(' . implode(' OR ', $parts) . ')', $args];
    }

    /**
     * WHERE fragment over minpin_reservations rows (native, indexed columns).
     *
     * @return array{0: string, 1: list<int>}
     */
    public function reservationCondition(): array
    {
        if ($this->unrestricted) {
            return ['1 = 1', []];
        }
        $parts = [];
        $args  = [];
        if ($this->ownRule && $this->linkedEmployeeId !== null) {
            $parts[] = 'employee_id = %d';
            $args[]  = $this->linkedEmployeeId;
        }
        if ($this->locationIds !== []) {
            $parts[] = 'location_id IN (' . implode(', ', array_fill(0, count($this->locationIds), '%d')) . ')';
            $args    = array_merge($args, $this->locationIds);
        }

        return $parts === [] ? ['1 = 0', []] : ['(' . implode(' OR ', $parts) . ')', $args];
    }
}
