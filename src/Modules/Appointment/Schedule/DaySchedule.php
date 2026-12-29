<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Schedule;

use MinPin\Modules\Appointment\Entities\ScheduleEntry;
use MinPin\Modules\Appointment\Enums\ScheduleType;

/**
 * One employee's schedule for one site-local date: work rows minus break and lunch rows
 *. Pure — no WordPress, no repositories.
 *
 * A break applies to a work row when the break has no location or the work row's location.
 * Rows without a start or an end time, and rows that do not end after they start, hold no
 * time and are skipped.
 */
final class DaySchedule
{
    /**
     * @param WorkingInterval[] $work   sorted by startMin, then locationId
     * @param BreakInterval[]   $breaks sorted by startMin, then locationId
     */
    private function __construct(
        private readonly bool $dayOff,
        private readonly array $work,
        private readonly array $breaks,
    ) {
    }

    /**
     * @param ScheduleEntry[] $entries rows of ONE employee for ONE site-local date, exactly as
     *                                 ScheduleRepository::getWorkingHours() returns them
     */
    public static function fromEntries(array $entries): self
    {
        $dayOff = false;
        $work = [];
        $breaks = [];

        foreach ($entries as $entry) {
            if ($entry->type === ScheduleType::DayOff) {
                $dayOff = true;
                continue;
            }
            if ($entry->startTime === null || $entry->endTime === null) {
                continue;
            }

            $startMin = self::minutes($entry->startTime);
            $endMin = self::minutes($entry->endTime);
            if ($startMin >= $endMin) {
                continue;
            }

            if ($entry->type === ScheduleType::Work) {
                $work[] = new WorkingInterval($startMin, $endMin, $entry->locationId);
            } else {
                $breaks[] = new BreakInterval($entry->type, $startMin, $endMin, $entry->locationId);
            }
        }

        return new self($dayOff, self::sorted($work), self::sorted($breaks));
    }

    /** true when any entry is ScheduleType::DayOff */
    public function isDayOff(): bool
    {
        return $this->dayOff;
    }

    /**
     * Work rows as intervals, breaks NOT subtracted (the admin override path).
     * Rows without start/end times are skipped. Sorted by startMin, then locationId.
     *
     * @param int[]|null $locationIn null = every location
     * @return WorkingInterval[]
     */
    public function workPeriods(?array $locationIn = null): array
    {
        return array_values(array_filter(
            $this->work,
            static fn (WorkingInterval $work): bool => $locationIn === null || in_array($work->locationId, $locationIn, true),
        ));
    }

    /**
     * Work rows minus the break/lunch rows that apply to them (a break applies to a work row
     * when break.locationId === null or break.locationId === work.locationId). A work row cut by
     * a break yields the parts before and after it; empty parts are dropped. Sorted like workPeriods().
     *
     * @param int[]|null $locationIn
     * @return WorkingInterval[]
     */
    public function workingIntervals(?array $locationIn = null): array
    {
        $intervals = [];
        foreach ($this->workPeriods($locationIn) as $work) {
            $parts = [[$work->startMin, $work->endMin]];
            foreach ($this->breaks as $break) {
                if (!self::appliesAt($break, $work->locationId)) {
                    continue;
                }
                $cut = [];
                foreach ($parts as [$start, $end]) {
                    if ($break->endMin <= $start || $break->startMin >= $end) {
                        $cut[] = [$start, $end];
                        continue;
                    }
                    if ($start < $break->startMin) {
                        $cut[] = [$start, $break->startMin];
                    }
                    if ($break->endMin < $end) {
                        $cut[] = [$break->endMin, $end];
                    }
                }
                $parts = $cut;
            }
            foreach ($parts as [$start, $end]) {
                $intervals[] = new WorkingInterval($start, $end, $work->locationId);
            }
        }

        return self::sorted($intervals);
    }

    /**
     * Break/lunch rows that apply at $locationId (same location rule) and overlap
     * [$startMin, $endMin). Sorted by startMin.
     *
     * @return BreakInterval[]
     */
    public function breaksOverlapping(int $startMin, int $endMin, ?int $locationId): array
    {
        return array_values(array_filter(
            $this->breaks,
            static fn (BreakInterval $break): bool => self::appliesAt($break, $locationId)
                && $break->startMin < $endMin
                && $startMin < $break->endMin,
        ));
    }

    private static function appliesAt(BreakInterval $break, ?int $locationId): bool
    {
        return $break->locationId === null || $break->locationId === $locationId;
    }

    /**
     * @template T of WorkingInterval|BreakInterval
     * @param T[] $intervals
     * @return T[]
     */
    private static function sorted(array $intervals): array
    {
        usort(
            $intervals,
            static fn (WorkingInterval|BreakInterval $a, WorkingInterval|BreakInterval $b): int =>
                [$a->startMin, $a->locationId ?? 0] <=> [$b->startMin, $b->locationId ?? 0],
        );

        return $intervals;
    }

    /** "HH:MM[:SS]" → minutes from midnight. */
    private static function minutes(string $time): int
    {
        $parts = explode(':', $time);

        return (int) $parts[0] * 60 + (int) ($parts[1] ?? 0);
    }
}
