<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Support;

use MinPin\Core\Customers\CustomerEraseService;
use MinPin\Modules\Appointment\Entities\ScheduleEntry;
use MinPin\Modules\Appointment\Enums\ScheduleType;
use MinPin\Modules\Appointment\Repositories\EmployeeRepository;
use MinPin\Modules\Appointment\Repositories\ReservationRepository;
use MinPin\Modules\Appointment\Repositories\ScheduleRepository;
use MinPin\Modules\Appointment\Schedule\DaySchedule;
use MinPin\Modules\Appointment\Schedule\WorkingInterval;
use MinPin\Modules\Appointment\Scope\BookingScope;
use MinPin\Modules\Appointment\Scope\BookingScopeSource;

/**
 * The bookings calendar: visits of a range of site days as light rows, and the hours of the people
 * in it. The number of queries does not depend on the number of visits, people or days.
 *
 * Scope: the reservation repository is a scoped view, so a viewer gets only the visits they may
 * see; the hours of a colleague outside the scope are null.
 */
class CalendarService
{
    /** Without a chosen status: a visit that took, or will take, somebody's time. */
    private const ON_THE_DAY = ['confirmed', 'pending', 'on-hold', 'completed', 'no-show'];

    /** Hours are drawn in the day and week views only. */
    private const DAYS_WITH_HOURS = 7;

    private const MAX_EMPLOYEES = 200;

    public function __construct(
        private readonly ReservationRepository $reservations,
        private readonly ScheduleRepository $schedules,
        private readonly EmployeeRepository $employees,
        private readonly EntityLabelResolver $labels,
        private readonly \DateTimeZone $siteTimezone,
        private readonly BookingScopeSource $scope,
        private readonly int $maxVisits = 3000,
    ) {
    }

    /**
     * @param string       $from     first site day, Y-m-d
     * @param string       $to       last site day, Y-m-d
     * @param list<string> $statuses none = the visits that take somebody's time
     * @return array<string, mixed>
     */
    public function build(string $from, string $to, ?int $employeeId, ?int $locationId, ?int $serviceId, array $statuses): array
    {
        $scope = $this->scope->current();
        $rows  = $scope->matchesNoBookings() ? [] : $this->reservations->findCalendarRows(
            $this->gmt($from),
            $this->gmt(self::nextDay($to)),
            $statuses === [] ? self::ON_THE_DAY : $statuses,
            array_filter(['employee_id' => $employeeId, 'location_id' => $locationId, 'service_id' => $serviceId]),
            $this->maxVisits + 1,
        );
        $incomplete = count($rows) > $this->maxVisits;
        $rows       = array_slice($rows, 0, $this->maxVisits);
        $staff      = $scope->matchesNoBookings() ? [] : $this->staff($scope, $from, $employeeId);
        $hours      = $this->hoursOf($scope, $staff, self::dates($from, $to), $locationId);

        return [
            'from'            => $from,
            'to'              => $to,
            'visits'          => $this->visits($rows),
            'employees'       => $scope->matchesNoBookings() ? [] : $this->people($rows, $hours, count(self::dates($from, $to)) <= self::DAYS_WITH_HOURS, $locationId),
            'dates'           => $scope->matchesNoBookings() ? [] : $this->specialDates($scope, $staff, $from, $to, $locationId),
            'nobody_works'    => self::nobodyWorks($hours),
            'services'        => $this->named($this->labels->serviceLabels(self::ids($rows, 'service_id'))),
            'locations'       => $this->named($this->labels->locationLabels(self::ids($rows, 'location_id'))),
            // From this day on some visits are missing.
            'incomplete_from' => $incomplete ? $this->site((string) $rows[count($rows) - 1]['start_gmt'])->format('Y-m-d') : null,
        ];
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private function visits(array $rows): array
    {
        $nameless  = array_filter($rows, static fn (array $r): bool => trim((string) $r['customer_name']) === '');
        $customers = $this->labels->customerLabels(self::ids(array_values($nameless), 'customer_id'));

        return array_map(function (array $row) use ($customers): array {
            $start = $this->site((string) $row['start_gmt']);
            $end   = $this->site((string) $row['end_gmt']);
            $name  = trim((string) $row['customer_name']);
            $name  = $name !== '' ? CustomerEraseService::shownName($name) : trim($customers[(int) $row['customer_id']] ?? '');

            return [
                'id'          => (int) $row['id'],
                'booking_id'  => (int) $row['booking_id'],
                'employee_id' => (int) $row['employee_id'],
                'service_id'  => (int) $row['service_id'],
                'location_id' => $row['location_id'] === null ? null : (int) $row['location_id'],
                'start'       => $start->format('Y-m-d\TH:i'),
                'end'         => $end->format('Y-m-d\TH:i'),
                'start_gmt'   => gmdate('Y-m-d\TH:i:s\Z', $start->getTimestamp()),
                'minutes'     => intdiv($end->getTimestamp() - $start->getTimestamp(), 60),
                'people'      => max(1, (int) $row['capacity']),
                'status'      => (string) $row['status'],
                'customer'    => $name !== '' ? $name : __('Guest', 'minpin'),
            ];
        }, $rows);
    }

    /**
     * Published employees in their own order. A scoped viewer gets themselves and the people of
     * their branches.
     *
     * @return list<int>
     */
    private function staff(BookingScope $scope, string $from, ?int $employeeId): array
    {
        if ($scope->isUnrestricted()) {
            $staff = array_map(static fn ($e): int => (int) $e->getId(), $this->employees->findAll([
                'status'   => 'published',
                'orderby'  => 'sort_order',
                'order'    => 'asc',
                'per_page' => self::MAX_EMPLOYEES,
            ]));
        } else {
            $staff = array_values(array_unique(array_filter([
                $scope->linkedEmployeeId(),
                ...$this->schedules->getEmployeeIdsAtLocations($scope->locationIds(), $from),
            ])));
        }

        return $employeeId === null ? $staff : array_values(array_intersect($staff, [$employeeId]));
    }

    /**
     * What differs from the usual week, one row per period, for every view including the month:
     * closures (employee_id 0), days off and special hours. A scoped viewer gets the closures of
     * their own locations, and of a colleague only the special hours there.
     *
     * @param list<int> $staff
     * @return list<array{employee_id: int, name: string, type: string, start_date: string, end_date: string}>
     */
    private function specialDates(BookingScope $scope, array $staff, string $from, string $to, ?int $locationId): array
    {
        $entries = $this->schedules->getExceptionsBetween($staff, $from, $to);
        if ($entries === []) {
            return [];
        }

        $me     = $scope->linkedEmployeeId();
        $places = $scope->isUnrestricted() ? null : $scope->locationIds();
        $mine   = $places === null || $me === null ? [] : $this->schedules->getLocationIds($me);
        $here   = $locationId === null ? $staff : $this->schedules->getEmployeeIdsAtLocations([$locationId], $from);

        $shown = array_filter($entries, static function (ScheduleEntry $e) use ($me, $places, $mine, $here, $locationId): bool {
            if ($e->employeeId !== ScheduleRepository::EVERYONE) {
                return in_array($e->employeeId, $here, true)
                    && ($e->type === ScheduleType::DayOff || $places === null || $e->employeeId === $me || in_array($e->locationId, $places, true));
            }

            return $e->locationId === null
                || (($locationId === null || $e->locationId === $locationId)
                    && ($places === null || in_array($e->locationId, [...$places, ...$mine], true)));
        });

        $closed = array_filter($shown, static fn (ScheduleEntry $e): bool => $e->employeeId === ScheduleRepository::EVERYONE);
        $names  = $this->labels->employeeLabels(array_values(array_unique(array_map(static fn (ScheduleEntry $e): int => $e->employeeId, array_diff_key($shown, $closed)))));
        $spots  = $this->labels->locationLabels(array_values(array_filter(array_map(static fn (ScheduleEntry $e): ?int => $e->locationId, $closed))));

        $dates = [];
        foreach ($shown as $key => $e) {
            $row = [
                'employee_id' => $e->employeeId,
                // Of the closed location; empty when the whole business is closed.
                'name'        => match (true) {
                    !isset($closed[$key])   => $names[$e->employeeId] ?? "#{$e->employeeId}",
                    $e->locationId === null => '',
                    default                 => $spots[$e->locationId] ?? "#{$e->locationId}",
                },
                'type'        => $e->type === ScheduleType::DayOff ? 'day_off' : 'hours',
                'start_date'  => (string) $e->startDate,
                'end_date'    => (string) ($e->endDate ?? $e->startDate),
            ];
            // The shifts and breaks of one period are one entry.
            $dates[implode('|', [...$row, isset($closed[$key]) ? $e->locationId : ''])] = $row;
        }

        return array_values($dates);
    }

    /**
     * The staff, then anyone else with a visit in the range. With a location chosen, only who works
     * or has a visit there.
     *
     * @param list<array<string, mixed>> $rows
     * @param array<int, list<array<string, mixed>>> $hours
     * @return list<array{id: int, name: string, days: list<array<string, mixed>>|null}>
     */
    private function people(array $rows, array $hours, bool $withHours, ?int $locationId): array
    {
        $visited = self::ids($rows, 'employee_id');
        $ids   = array_values(array_unique([...array_keys($hours), ...$visited]));
        $names = $this->labels->employeeLabels($ids);

        $people = [];
        foreach ($ids as $id) {
            if (!isset($names[$id])) {
                continue;
            }
            $days = $withHours ? $hours[$id] ?? null : null;
            $worksHere = $days === null ? $locationId === null : array_filter($days, static fn (array $d): bool => $d['work'] !== []) !== [];
            if ($locationId !== null && !$worksHere && !in_array($id, $visited, true)) {
                continue;
            }
            $people[] = ['id' => $id, 'name' => $names[$id], 'days' => $days];
        }

        return $people;
    }

    /**
     * The hours of the staff the viewer may see, day by day. One query, however long the range.
     *
     * @param list<int> $staff
     * @param list<string> $dates
     * @return array<int, list<array{date: string, day_off: bool, work: list<array{start: int, end: int}>, breaks: list<array{start: int, end: int, type: string}>}>>
     */
    private function hoursOf(BookingScope $scope, array $staff, array $dates, ?int $locationId): array
    {
        $entries = $this->schedules->getWorkingHoursForDates($staff, $dates);
        $hours   = [];
        foreach ($staff as $id) {
            // null = every location: everyone's hours for an unrestricted viewer, one's own always.
            $places = $scope->isUnrestricted() || $id === $scope->linkedEmployeeId() ? null : $scope->locationIds();
            if ($locationId !== null) {
                $places = $places === null || in_array($locationId, $places, true) ? [$locationId] : [];
            }
            $hours[$id] = array_map(static fn (string $date): array => self::dayHours($date, $entries[$id][$date] ?? [], $places), $dates);
        }

        return $hours;
    }

    /**
     * The days on which none of the staff works: the month shades them like the week does.
     *
     * @param array<int, list<array{date: string, work: list<array{start: int, end: int}>}>> $hours
     * @return list<string>
     */
    private static function nobodyWorks(array $hours): array
    {
        $days = [];
        foreach ($hours as $person) {
            foreach ($person as $day) {
                $days[$day['date']] = ($days[$day['date']] ?? false) || $day['work'] !== [];
            }
        }

        return array_keys(array_filter($days, static fn (bool $works): bool => !$works));
    }

    /**
     * @param ScheduleEntry[] $entries
     * @param int[]|null      $places
     * @return array{date: string, day_off: bool, work: list<array{start: int, end: int}>, breaks: list<array{start: int, end: int, type: string}>}
     */
    private static function dayHours(string $date, array $entries, ?array $places): array
    {
        $day    = DaySchedule::fromEntries($entries);
        $work   = $day->isDayOff() ? [] : $day->workPeriods($places);
        $breaks = [];
        foreach ($work as $period) {
            foreach ($day->breaksOverlapping($period->startMin, $period->endMin, $period->locationId) as $break) {
                $breaks[$break->startMin . '-' . $break->endMin] = [
                    'start' => $break->startMin, 'end' => $break->endMin, 'type' => $break->type->value,
                ];
            }
        }

        return [
            'date'    => $date,
            'day_off' => $day->isDayOff(),
            'work'    => array_map(static fn (WorkingInterval $w): array => ['start' => $w->startMin, 'end' => $w->endMin], $work),
            'breaks'  => array_values($breaks),
        ];
    }

    /**
     * @param array<int, string> $labels
     * @return list<array{id: int, name: string}>
     */
    private function named(array $labels): array
    {
        return array_map(static fn (int $id, string $name): array => ['id' => $id, 'name' => $name], array_keys($labels), $labels);
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<int>
     */
    private static function ids(array $rows, string $column): array
    {
        return array_values(array_unique(array_filter(array_map('intval', array_column($rows, $column)))));
    }

    /** @return list<string> */
    private static function dates(string $from, string $to): array
    {
        $dates = [];
        for ($date = $from; $date <= $to; $date = self::nextDay($date)) {
            $dates[] = $date;
        }

        return $dates;
    }

    private static function nextDay(string $date): string
    {
        return (new \DateTimeImmutable($date, new \DateTimeZone('UTC')))->modify('+1 day')->format('Y-m-d');
    }

    /** The first moment of a site day; the clocks may skip midnight itself. */
    private function gmt(string $siteDate): string
    {
        return gmdate('Y-m-d H:i:s', (new \DateTimeImmutable($siteDate, $this->siteTimezone))->getTimestamp());
    }

    private function site(string $gmt): \DateTimeImmutable
    {
        return (new \DateTimeImmutable($gmt, new \DateTimeZone('UTC')))->setTimezone($this->siteTimezone);
    }
}
