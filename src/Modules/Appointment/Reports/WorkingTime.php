<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Reports;

use MinPin\Modules\Appointment\Repositories\ScheduleRepository;
use MinPin\Modules\Appointment\Schedule\DaySchedule;

/** Working minutes of the published employees over a period, breaks taken out. */
final class WorkingTime
{
    private const DAYS_AT_ONCE = 200;

    public function __construct(private readonly ScheduleRepository $schedules)
    {
    }

    /**
     * @param list<int> $employees
     * @return array{total: int, part: array<int, int>, employee: array<int, int>, location: array<int|string, int>}
     */
    public function minutes(AnalyticsPeriod $period, AnalyticsFilter $filter, array $employees): array
    {
        $out  = ['total' => 0, 'part' => [], 'employee' => [], 'location' => []];
        $dates = [];
        $parts = [];
        $part  = 0;
        for ($date = $period->from; $date <= $period->to; $date = $date->modify('+1 day')) {
            $dates[] = $day = $date->format('Y-m-d');
            $parts[$day] = $part = $period->partOf($date, $part);
        }
        // By portions: ten years of thirty people do not have to be in memory at once.
        foreach (array_chunk($dates, self::DAYS_AT_ONCE) as $some) {
            foreach ($this->schedules->getWorkingHoursForDates($employees, $some) as $employee => $days) {
                foreach ($days as $day => $entries) {
                    foreach (DaySchedule::fromEntries($entries)->workingIntervals() as $shift) {
                        if (!$filter->coversShift($employee, $shift->locationId)) {
                            continue;
                        }
                        $minutes  = $shift->endMin - $shift->startMin;
                        $location = $shift->locationId ?? '';
                        $part     = $parts[$day];
                        $out['total']               += $minutes;
                        $out['part'][$part]          = ($out['part'][$part] ?? 0) + $minutes;
                        $out['employee'][$employee]  = ($out['employee'][$employee] ?? 0) + $minutes;
                        $out['location'][$location]  = ($out['location'][$location] ?? 0) + $minutes;
                    }
                }
            }
        }

        return $out;
    }
}
