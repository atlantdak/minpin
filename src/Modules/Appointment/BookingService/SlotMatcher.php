<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\BookingService;

use MinPin\Modules\Appointment\AvailabilityCalculator;
use MinPin\Modules\Appointment\Entities\Reservation;
use MinPin\Modules\Appointment\Entities\Service;
use MinPin\Modules\Appointment\Entities\SlotOption;
use MinPin\Modules\Appointment\Repositories\ServiceRepository;
use MinPin\Modules\Appointment\WorkingPeriodFit;

/**
 * Checks one reservation of a booking write by its start instant.
 *
 * Both modes take employee and location from the request, never from the schedule,
 * and count reservations of the same booking checked earlier in this request with
 * their actual capacity. Callers run it under EmployeeBookingLock.
 */
final class SlotMatcher
{
    public function __construct(
        private readonly AvailabilityCalculator $calculator,
        private readonly ServiceRepository $services,
        private readonly ?string $siteTimezone = null,
    ) {
    }

    /**
     * Whether the reservation may take its time, and the break that decided it.
     *
     * OfferedSlot:   unchanged matching against getAvailableSlots() (breaks never produce slots there);
     *                $allowBreaks is ignored; a miss is SlotCheckResult(false) with no break.
     * WorkingPeriod: maps AvailabilityCalculator::checkWorkingPeriod(..., $allowBreaks):
     *                Fits → (true, break-or-null); OverlapsBreak → (false, break);
     *                OutsideWorkingHours → (false, null, isOutsideHours); NoCapacity → (false, null).
     *
     * end_utc is the reservation's stored end. WorkingPeriod checks the window up to it (the
     * calculator never checks less than start + duration); OfferedSlot ignores it — an offered
     * slot lasts the service duration, and the pipeline stores exactly that end for it.
     *
     * @param array{service_id:int, employee_id:int, location_id:?int, start_utc:\DateTimeImmutable, capacity:int, end_utc?:\DateTimeImmutable} $reservation
     * @param Reservation[] $pendingReservations reservations of the same booking already checked in this request
     */
    public function check(
        SlotCheckMode $mode,
        array $reservation,
        ?int $excludeBookingId,
        array $pendingReservations,
        bool $allowBreaks = false,
    ): SlotCheckResult {
        $serviceId = (int) $reservation['service_id'];
        $employeeId = (int) $reservation['employee_id'];
        $locationId = isset($reservation['location_id']) ? (int) $reservation['location_id'] : null;
        $capacity = (int) $reservation['capacity'];
        $startUtc = $reservation['start_utc']->setTimezone(new \DateTimeZone('UTC'));

        if ($mode === SlotCheckMode::WorkingPeriod) {
            $period = $this->calculator->checkWorkingPeriod(
                $serviceId,
                $employeeId,
                $locationId,
                $startUtc,
                $capacity,
                $excludeBookingId,
                $pendingReservations,
                isset($reservation['end_utc']) ? $reservation['end_utc']->setTimezone(new \DateTimeZone('UTC')) : null,
                $allowBreaks,
            );

            return match ($period->fit) {
                WorkingPeriodFit::Fits => new SlotCheckResult(true, $period->break),
                WorkingPeriodFit::OverlapsBreak => new SlotCheckResult(false, $period->break),
                WorkingPeriodFit::OutsideWorkingHours => new SlotCheckResult(false, isOutsideHours: true),
                WorkingPeriodFit::NoCapacity => new SlotCheckResult(false),
            };
        }

        $service = $this->services->findById($serviceId);
        if (!$service instanceof Service) {
            return new SlotCheckResult(false);
        }

        $tz = $this->timezone();
        $local = $startUtc->setTimezone($tz);
        $date = $local->format('Y-m-d');
        $time = $local->format('H:i');

        // getAvailableSlots() keys slots by local "Y-m-d" / "H:i" and builds each slot
        // instant from that local string. Only an instant the same construction yields
        // can be an offered slot: this rejects seconds and the second occurrence of a
        // repeated DST hour (PHP resolves the local string to the first occurrence).
        $offeredInstant = new \DateTimeImmutable($date . ' ' . $time, $tz);
        if ($offeredInstant->getTimestamp() !== $startUtc->getTimestamp()) {
            return new SlotCheckResult(false);
        }

        $args = [
            'date_from' => $date,
            'date_to' => (new \DateTimeImmutable($date))->modify('+1 day')->format('Y-m-d'),
            'employee_in' => [$employeeId],
            'pending_reservations' => $pendingReservations,
        ];
        if ($excludeBookingId !== null) {
            $args['booking_not_in'] = [$excludeBookingId];
        }

        $slots = $this->calculator->getAvailableSlots($service, $args);

        foreach ($slots[$date][$time] ?? [] as $option) {
            if (
                $option instanceof SlotOption
                && $option->employeeId === $employeeId
                && $option->locationId === $locationId
                && $option->freeCapacity >= $capacity
            ) {
                return new SlotCheckResult(true);
            }
        }

        return new SlotCheckResult(false);
    }

    /**
     * Kept for existing callers: check() with breaks never allowed.
     *
     * @param array{service_id:int, employee_id:int, location_id:?int, start_utc:\DateTimeImmutable, capacity:int, end_utc?:\DateTimeImmutable} $reservation
     * @param Reservation[] $pendingReservations reservations of the same booking already checked in this request
     */
    public function isAvailable(
        SlotCheckMode $mode,
        array $reservation,
        ?int $excludeBookingId,
        array $pendingReservations,
    ): bool {
        return $this->check($mode, $reservation, $excludeBookingId, $pendingReservations)->available;
    }

    private function timezone(): \DateTimeZone
    {
        $name = $this->siteTimezone
            ?? (function_exists('wp_timezone_string') ? wp_timezone_string() : 'UTC');

        return new \DateTimeZone($name !== '' ? $name : 'UTC');
    }
}
