<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment;

use MinPin\Modules\Appointment\Entities\Reservation;
use MinPin\Modules\Appointment\Entities\Service;
use MinPin\Modules\Appointment\Entities\SlotOption;
use MinPin\Modules\Appointment\Repositories\ReservationRepository;
use MinPin\Modules\Appointment\Repositories\ScheduleRepository;
use MinPin\Modules\Appointment\Repositories\ServiceEmployeeRepository;
use MinPin\Modules\Appointment\Repositories\ServiceRepository;
use MinPin\Modules\Appointment\Schedule\DaySchedule;

class AvailabilityCalculator
{
    public function __construct(
        private readonly ScheduleRepository $scheduleRepo,
        private readonly ReservationRepository $reservationRepo,
        private readonly ServiceRepository $serviceRepo,
        private readonly ServiceEmployeeRepository $seRepo,
        private readonly SettingsAdapter $settings,
        private readonly ?string $siteTimezone = null, // null → wp_timezone_string(); tests pass an explicit zone
        private readonly ?\Closure $clock = null, // null → the current instant; tests pass a fixed one
    ) {
    }

    /**
     * $args['pending_reservations'] (Reservation[]): reservations of the booking being written that
     * are not in the database yet. They block with their actual capacity — unlike $cartItems, which
     * block the whole period at the service's maximum capacity.
     *
     * $args['capacity'] (int): people in the visit. Only slots with room for all of them, and only
     * employees who take a group of this size.
     *
     * $args['whole_days'] (bool): since_today and the booking window limit whole site-local days
     * only, so today's past hours are returned too. For administrators, who may record a visit
     * that has already started; what a customer is offered is limited to the minute.
     *
     * @return array<string, array<string, SlotOption[]>>
     */
    public function getAvailableSlots(Service $service, array $args = [], array $cartItems = []): array
    {
        $dateFrom = $args['date_from'] ?? gmdate('Y-m-d');
        $dateTo = $args['date_to'] ?? gmdate('Y-m-d', strtotime('+30 days'));
        $skipRules = $args['skip_rules'] ?? false;

        // Exclusive end -- same date means no results
        if ($dateFrom >= $dateTo) {
            return [];
        }

        // Site timezone for slot construction — the zone SlotMatcher and ReservationTimes use too
        $tz = $this->siteTimezone();
        $now = $this->now()->setTimezone($tz);

        // Bounds for a slot's start instant. The date clamps below only skip whole days.
        $earliestStart = null;
        $latestStart = null;

        // Amendment K: since_today -- clamp dateFrom to now
        if ($args['since_today'] ?? true) {
            $earliestStart = $now;
            $today = $now->format('Y-m-d');
            if ($dateFrom < $today) {
                $dateFrom = $today;
            }
        }

        // Resolve employees
        $serviceEmployeeIds = $service->getEmployeeIds();
        if (isset($args['employee_in'])) {
            $serviceEmployeeIds = array_intersect($serviceEmployeeIds, $args['employee_in']);
        }
        if (empty($serviceEmployeeIds)) {
            return [];
        }

        // Min/max booking date clamping (unless skip_rules)
        if (!$skipRules) {
            $timeBefore = $service->getTimeBeforeBooking();
            $maxAdvance = $service->getMaxAdvanceBooking();
            if ($timeBefore !== null) {
                $minBooking = $now->modify('+' . $timeBefore . ' minutes');
                $earliestStart = $earliestStart === null ? $minBooking : max($earliestStart, $minBooking);
                $dateFrom = max($dateFrom, $minBooking->format('Y-m-d'));
            }
            if ($maxAdvance !== null) {
                $latestStart = $now->modify('+' . $maxAdvance . ' minutes');
                // $dateTo is exclusive: the day of the latest start itself stays in the range
                $dateTo = min($dateTo, $latestStart->modify('+1 day')->format('Y-m-d'));
            }
            if ($dateFrom >= $dateTo) {
                return [];
            }
        }

        if ($args['whole_days'] ?? false) {
            $earliestStart = null;
            $latestStart = null;
        }

        $timeStep = $service->getEffectiveTimeStep($this->settings);
        $bufferBefore = $service->getBufferTimeBefore();
        $bufferAfter = $service->getBufferTimeAfter();
        $alignment = $this->settings->getTimeStepAlignment();
        $isGroup = $service->isGroupService();
        $locationIn = $args['location_in'] ?? null;

        // Load blocking reservations for date range. findAllBlocking() compares these
        // dates with UTC columns while $dateFrom is a site-local date: in zones ahead
        // of UTC the first local morning starts on the previous UTC day.
        $firstDate = new \DateTimeImmutable($dateFrom);
        $endDate   = new \DateTimeImmutable($dateTo);
        $blockingArgs = [
            'employee_id' => array_values($serviceEmployeeIds),
            'from_date' => $firstDate->modify('-1 day')->format('Y-m-d'),
            'to_date' => $dateTo,
        ];
        if (isset($args['booking_not_in'])) {
            $blockingArgs['booking_not_in'] = $args['booking_not_in'];
        }
        $blockingOf = [];
        foreach ($this->reservationRepo->findAllBlocking($blockingArgs) as $reservation) {
            $blockingOf[$reservation->getEmployeeId()][] = $reservation;
        }
        $dates = [];
        for ($date = $firstDate; $date < $endDate; $date = $date->modify('+1 day')) {
            $dates[] = $date->format('Y-m-d');
        }
        $hoursOf = $this->scheduleRepo->getWorkingHoursForDates(array_values($serviceEmployeeIds), $dates);

        $result = [];
        /** @var array<string, array<int, \DateTimeImmutable>> $instants date => minute of the day => instant */
        $instants = [];

        foreach ($serviceEmployeeIds as $employeeId) {
            $effectiveDuration = $service->getEffectiveDuration($employeeId);
            $effectiveMaxCap = $service->getEffectiveMaxCapacity($employeeId);
            $effectiveMinCap = $service->getEffectiveMinCapacity($employeeId);
            $people = $args['capacity'] ?? null;
            if ($people !== null && ($people < $effectiveMinCap || $people > $effectiveMaxCap)) {
                continue;
            }
            // Fewer seats than the smallest group cannot be sold to anyone.
            $seatsNeeded = $people ?? $effectiveMinCap;

            // Amendment K: Clone cart items with maxCapacity to fully block the period
            $allBlocking = $blockingOf[$employeeId] ?? [];
            foreach ($cartItems as $cartItem) {
                $clone = clone $cartItem;
                $clone->setCapacity($effectiveMaxCap);
                $allBlocking[] = $clone;
            }

            // Spec D6: reservations of the booking being written, with their actual capacity.
            foreach ($args['pending_reservations'] ?? [] as $pending) {
                $allBlocking[] = $pending;
            }

            // Iterate dates
            foreach ($dates as $dateStr) {
                $day = DaySchedule::fromEntries($hoursOf[$employeeId][$dateStr] ?? []);
                if ($day->isDayOff()) {
                    continue;
                }

                // Site-timezone instants (SlotMatcher rebuilds offered instants the same way), made once per minute.
                $at = function (int $minute) use (&$instants, $dateStr, $tz): \DateTimeImmutable {
                    return $instants[$dateStr][$minute]
                        ??= new \DateTimeImmutable($dateStr . ' ' . $this->minutesToTime($minute) . ':00', $tz);
                };
                // On a day the clocks change, wall-clock minutes are not elapsed minutes: some times do not
                // exist, and a visit ends its duration after the start, not at start + duration on the wall.
                $clocksChange = $at(1440)->getTimestamp() - $at(0)->getTimestamp() !== 86400;
                $dayBlocking = $allBlocking === [] ? [] : $this->overlapping($allBlocking, $at(0), $at(1440));

                // Spec §17.3 (D18): slots are built per part of a work row between its breaks, so a
                // break never produces a slot; a slot with its buffers must fit inside one part.
                foreach ($day->workingIntervals($locationIn) as $interval) {
                    $periodStart = $interval->startMin + $bufferBefore;
                    $periodEnd = $interval->endMin - $bufferAfter;

                    if ($periodStart >= $periodEnd) {
                        continue;
                    }

                    $slotStart = $periodStart;

                    // Alignment
                    if ($alignment === 'hour') {
                        $slotStart = (int) (ceil($periodStart / 60) * 60);
                        if ($slotStart < $periodStart) {
                            $slotStart += 60;
                        }
                    }

                    // Amendment K: Last-slot realignment loop
                    while (true) {
                        $slotEnd = $slotStart + $effectiveDuration;
                        if ($slotEnd > $periodEnd) {
                            break;
                        }

                        $bufSlotStart = $slotStart - $bufferBefore;
                        $bufSlotEnd = $slotEnd + $bufferAfter;

                        $timeStr = $this->minutesToTime($slotStart);

                        $slotStartDt = $at($slotStart);
                        $exists = !$clocksChange || $slotStartDt->format('H:i') === $timeStr;
                        [$slotEndDt, $bufStartDt, $bufEndDt] = $clocksChange
                            ? [
                                self::plusMinutes($slotStartDt, $effectiveDuration),
                                self::plusMinutes($slotStartDt, -$bufferBefore),
                                self::plusMinutes($slotStartDt, $effectiveDuration + $bufferAfter),
                            ]
                            : [$at($slotEnd), $at($bufSlotStart), $at($bufSlotEnd)];

                        $freeCapacity = $this->calculateFreeCapacity(
                            $dayBlocking, $service, $employeeId, $interval->locationId,
                            $slotStartDt, $slotEndDt, $bufStartDt, $bufEndDt,
                            $effectiveMaxCap, $effectiveMinCap, $isGroup,
                        );

                        $withinBookingWindow = ($earliestStart === null || $slotStartDt >= $earliestStart)
                            && ($latestStart === null || $slotStartDt <= $latestStart);

                        if ($exists && $freeCapacity >= max(1, $seatsNeeded) && $withinBookingWindow) {
                            $result[$dateStr][$timeStr][] = new SlotOption(
                                employeeId: $employeeId,
                                locationId: $interval->locationId,
                                minCapacity: $effectiveMinCap,
                                freeCapacity: $freeCapacity,
                            );
                        }

                        $nextStart = $slotStart + $timeStep;

                        // Last-slot realignment
                        if ($nextStart + $effectiveDuration > $periodEnd && $slotEnd < $periodEnd) {
                            $lastValid = $periodEnd - $effectiveDuration;
                            if ($lastValid > $slotStart) {
                                $slotStart = $lastValid;
                                continue;
                            }
                        }

                        $slotStart = $nextStart;
                    }
                }
            }
        }

        return $result;
    }

    /**
     * Admin "working period" check: the reservation starting at
     * the instant $startUtc fits a work row of the employee on the site-local date and enough
     * capacity is free. No time-step grid, no min/max booking window, no since_today —
     * administrators may book off the grid and outside booking rules.
     *
     * The checked window ends at max($endUtc, start + effective duration). An admin may store a
     * reservation longer than the service (payload end_gmt): that real end must fit the working
     * period and must not overlap another booking. An $endUtc before the derived end never
     * shrinks the window. Buffers extend around the window as they do around the derived end.
     *
     * Order of outcomes:
     *  - unknown service, a day off, or no work row (breaks ignored) holds the window at the
     *    location → OutsideWorkingHours;
     *  - not enough free capacity → NoCapacity;
     *  - a break or lunch that applies at the work row's location overlaps the window and
     *    !$allowBreaks → OverlapsBreak with the first overlapping break;
     *  - otherwise Fits, carrying the first overlapping break when one was allowed.
     *
     * @param ?int $locationId null → location of the first work row that holds the window
     * @param Reservation[] $pendingReservations reservations of the same booking checked
     *                                           earlier in this request, actual capacity
     * @param ?\DateTimeImmutable $endUtc the reservation's stored end; null → start + duration
     * @param bool $allowBreaks breaks count as working time (the admin confirmed, spec §17.3)
     */
    public function checkWorkingPeriod(
        int $serviceId,
        int $employeeId,
        ?int $locationId,
        \DateTimeImmutable $startUtc,
        int $capacity,
        ?int $excludeBookingId = null,
        array $pendingReservations = [],
        ?\DateTimeImmutable $endUtc = null,
        bool $allowBreaks = false,
    ): WorkingPeriodCheck {
        $service = $this->serviceRepo->findById($serviceId);
        if (!$service instanceof Service) {
            return new WorkingPeriodCheck(WorkingPeriodFit::OutsideWorkingHours);
        }

        // Local date and wall-clock minutes only choose the working period; every
        // instant below is computed from $startUtc itself.
        $local = $startUtc->setTimezone($this->siteTimezone());
        $day = DaySchedule::fromEntries(
            $this->scheduleRepo->getWorkingHours($employeeId, new \DateTimeImmutable($local->format('Y-m-d'))),
        );
        if ($day->isDayOff()) {
            return new WorkingPeriodCheck(WorkingPeriodFit::OutsideWorkingHours);
        }

        $duration = $service->getEffectiveDuration($employeeId);
        $slotStartDt = $startUtc->setTimezone(new \DateTimeZone('UTC'));
        $slotEndDt = $slotStartDt->modify('+' . $duration . ' minutes');
        if ($endUtc !== null && $endUtc > $slotEndDt) {
            $slotEndDt = $endUtc->setTimezone(new \DateTimeZone('UTC'));
        }
        $slotStartMin = (int) $local->format('G') * 60 + (int) $local->format('i');
        // Minutes the window lasts (rounded up), counted on the start's local wall clock.
        $slotEndMin = $slotStartMin + (int) ceil(($slotEndDt->getTimestamp() - $slotStartDt->getTimestamp()) / 60);

        $period = null;
        foreach ($day->workPeriods($locationId === null ? null : [$locationId]) as $work) {
            if ($slotStartMin >= $work->startMin && $slotEndMin <= $work->endMin) {
                $period = $work;
                break;
            }
        }
        if ($period === null) {
            return new WorkingPeriodCheck(WorkingPeriodFit::OutsideWorkingHours);
        }

        $bufferBefore = $service->getBufferTimeBefore();
        $bufferAfter = $service->getBufferTimeAfter();
        $bufStartDt = $slotStartDt->modify('-' . $bufferBefore . ' minutes');
        $bufEndDt = $slotEndDt->modify('+' . $bufferAfter . ' minutes');

        // findAllBlocking() compares from_date/to_date against the reservation's
        // start_utc/end_utc columns, while the overlap check below reads the buffer
        // columns — a reservation whose buffer crosses into the previous or next UTC
        // day but whose start_utc/end_utc stay inside it would otherwise be missed.
        // Widen by one day on each side; calculateFreeCapacity() still filters by
        // exact overlap, so the result stays exact.
        $blockingArgs = [
            'employee_id' => $employeeId,
            'from_date' => $bufStartDt->modify('-1 day')->format('Y-m-d'),
            'to_date' => $bufEndDt->modify('+1 day')->format('Y-m-d'),
        ];
        if ($excludeBookingId !== null) {
            $blockingArgs['booking_not_in'] = [$excludeBookingId];
        }
        $blocking = array_merge(
            $this->reservationRepo->findAllBlocking($blockingArgs),
            array_values($pendingReservations),
        );

        $free = $this->calculateFreeCapacity(
            $blocking, $service, $employeeId, $period->locationId,
            $slotStartDt, $slotEndDt, $bufStartDt, $bufEndDt,
            $service->getEffectiveMaxCapacity($employeeId),
            $service->getEffectiveMinCapacity($employeeId),
            $service->isGroupService(),
        );
        if ($free < $capacity) {
            return new WorkingPeriodCheck(WorkingPeriodFit::NoCapacity);
        }

        // The window without buffers, as for the work row.
        $break = $day->breaksOverlapping($slotStartMin, $slotEndMin, $period->locationId)[0] ?? null;
        if ($break === null) {
            return new WorkingPeriodCheck(WorkingPeriodFit::Fits);
        }

        return new WorkingPeriodCheck($allowBreaks ? WorkingPeriodFit::Fits : WorkingPeriodFit::OverlapsBreak, $break);
    }

    /**
     * Kept for existing callers: checkWorkingPeriod() with breaks never allowed, as a boolean.
     *
     * @param Reservation[] $pendingReservations
     */
    public function hasCapacityInWorkingPeriod(
        int $serviceId,
        int $employeeId,
        ?int $locationId,
        \DateTimeImmutable $startUtc,
        int $capacity,
        ?int $excludeBookingId = null,
        array $pendingReservations = [],
        ?\DateTimeImmutable $endUtc = null,
    ): bool {
        return $this->checkWorkingPeriod(
            $serviceId,
            $employeeId,
            $locationId,
            $startUtc,
            $capacity,
            $excludeBookingId,
            $pendingReservations,
            $endUtc,
        )->fits();
    }

    /**
     * @param Reservation[] $reservations
     * @return Reservation[] those whose time with buffers touches the period
     */
    private function overlapping(array $reservations, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        return array_filter($reservations, static fn (Reservation $r): bool => $from < $r->getBufferEnd()->getUtc()
            && $r->getBufferStart()->getUtc() < $to);
    }

    /**
     * @param Reservation[] $blocking
     */
    private function calculateFreeCapacity(
        array $blocking,
        Service $service,
        int $employeeId,
        ?int $locationId,
        \DateTimeImmutable $slotStart,
        \DateTimeImmutable $slotEnd,
        \DateTimeImmutable $bufStart,
        \DateTimeImmutable $bufEnd,
        int $maxCapacity,
        int $minCapacity,
        bool $isGroup,
    ): int {
        $usedCapacity = 0;

        foreach ($blocking as $reservation) {
            if ($reservation->getEmployeeId() !== $employeeId) {
                continue;
            }

            $resStart = $reservation->getBufferStart()->getUtc();
            $resEnd = $reservation->getBufferEnd()->getUtc();

            // Check buffer-time overlap
            $overlaps = $bufStart < $resEnd && $resStart < $bufEnd;

            if (!$overlaps) {
                continue;
            }

            if ($isGroup) {
                $sameService = $reservation->getServiceId() === $service->getId();
                $sameLocation = $reservation->getLocationId() === $locationId;
                // Amendment L1: compare timestamps, not objects
                $exactTime = $reservation->getStart()->getUtc()->getTimestamp() === $slotStart->getTimestamp()
                    && $reservation->getEnd()->getUtc()->getTimestamp() === $slotEnd->getTimestamp();

                if ($sameService && $sameLocation && $exactTime) {
                    $usedCapacity += $reservation->getCapacity();
                } else {
                    return 0;
                }
            } else {
                return 0;
            }
        }

        $remaining = $maxCapacity - $usedCapacity;
        return max(0, $remaining);
    }

    /** Elapsed minutes, whatever the clock on the wall does meanwhile. */
    private static function plusMinutes(\DateTimeImmutable $instant, int $minutes): \DateTimeImmutable
    {
        return $instant->setTimestamp($instant->getTimestamp() + $minutes * 60);
    }

    private function now(): \DateTimeImmutable
    {
        return $this->clock !== null ? ($this->clock)() : new \DateTimeImmutable('now');
    }

    private function siteTimezone(): \DateTimeZone
    {
        $name = $this->siteTimezone
            ?? (function_exists('wp_timezone_string') ? wp_timezone_string() : 'UTC');

        return new \DateTimeZone($name !== '' ? $name : 'UTC');
    }

    private function minutesToTime(int $minutes): string
    {
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;
        return sprintf('%02d:%02d', $h, $m);
    }
}
