<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Support;

use MinPin\Core\Customers\CustomerRepository;
use MinPin\Core\Payments\PaymentAggregationService;
use MinPin\Modules\Appointment\Entities\Booking;
use MinPin\Modules\Appointment\Entities\Employee;
use MinPin\Modules\Appointment\Entities\Reservation;
use MinPin\Modules\Appointment\Entities\ScheduleEntry;
use MinPin\Modules\Appointment\Repositories\BookingRepository;
use MinPin\Modules\Appointment\Repositories\EmployeeRepository;
use MinPin\Modules\Appointment\Repositories\ReservationRepository;
use MinPin\Modules\Appointment\Repositories\ScheduleRepository;
use MinPin\Modules\Appointment\Repositories\ServiceEmployeeRepository;
use MinPin\Modules\Appointment\Repositories\ServiceRepository;
use MinPin\Modules\Appointment\Schedule\DaySchedule;
use MinPin\Modules\Appointment\Schedule\WorkingInterval;
use MinPin\Modules\Appointment\Scope\BookingScope;
use MinPin\Modules\Appointment\Scope\BookingScopeSource;

/**
 * The `board` part of the Overview payload: today by employee, what waits for an answer, and the
 * numbers beside the links. Everything is read in batches (no query per employee or per booking).
 *
 * Scope: the booking and reservation repositories are scoped views. Site-wide numbers (services,
 * employees, customers) and the hours of colleagues are left out for a scoped viewer. No scope
 * source is deny-all. A number the viewer may not read is null, never zero.
 */
class OverviewBoardService
{
    use OverviewRowText;

    /** A visit with one of these statuses took, or will take, somebody's time. */
    private const ON_THE_DAY = ['confirmed', 'pending', 'on-hold', 'completed', 'no-show'];

    /** Same statuses as "Today's schedule" and "Upcoming" in features/bookings/filters/bookingPresets.ts. */
    private const SCHEDULED = ['confirmed', 'pending', 'on-hold'];

    private const WAITING_PER_KIND = 4;
    private const MAX_EMPLOYEES    = 50;
    private const DAY_MINUTES      = 1440;

    /** @param (\Closure(): bool)|null $formPlaced is the booking form on a published page? */
    public function __construct(
        private readonly BookingRepository $bookings,
        private readonly ReservationRepository $reservations,
        private readonly PaymentAggregationService $payments,
        private readonly MoneyFormatter $money,
        private readonly EntityLabelResolver $labels,
        private readonly ScheduleRepository $schedules,
        private readonly EmployeeRepository $employees,
        private readonly ServiceRepository $services,
        private readonly CustomerRepository $customers,
        private readonly \DateTimeZone $siteTimezone,
        private readonly ?BookingScopeSource $scope = null,
        private readonly ?\Closure $formPlaced = null,
        private readonly ?ServiceEmployeeRepository $links = null,
    ) {
    }

    /**
     * @param callable(string): bool $can the viewer's capabilities
     * @return array<string, mixed>
     */
    public function build(\DateTimeImmutable $now, callable $can): array
    {
        $siteNow   = $now->setTimezone($this->siteTimezone);
        $scope     = $this->scope?->current() ?? BookingScope::denyAll();
        $wide      = $scope->isUnrestricted();
        $blind     = $scope->matchesNoBookings();
        $seesMoney = !$blind && $can('minpin_read_payments');

        [$week, $bookings, $missed] = $blind ? [[], [], null] : $this->weekVisits($siteNow);
        $today             = $week[$siteNow->format('Y-m-d')] ?? [];
        $pending           = $blind ? [] : $this->bookings->findAll([
            'status'   => OverviewReportService::TO_CONFIRM,
            'orderby'  => 'date_created_gmt',
            'order'    => 'asc',
            'per_page' => self::WAITING_PER_KIND,
        ]);

        $employees = $blind ? [] : $this->people($scope, $today, $siteNow);
        [$booked, $working] = $this->bookedTime($employees, $today);
        [$unpaid, $toCollect] = $seesMoney ? $this->waitingToPay($today, $bookings) : [[], null];

        return [
            'date'               => $siteNow->format('Y-m-d'),
            'now'                => self::minuteOfDay($siteNow),
            'visits_by_day'      => $this->visitsByDay($week, $siteNow),
            'employees'          => $employees,
            'locations'          => $this->locations($employees, $today),
            'visits'             => $this->visitRows($today, $bookings),
            'booked_minutes'     => $booked,
            'working_minutes'    => $working,
            'pending_since'      => $pending === [] ? null : ($this->isoUtc($pending[0]->getDateCreatedGmt()) ?: null),
            'waiting'            => [
                ...$this->waitingToConfirm($pending),
                ...$unpaid,
            ],
            'to_collect'         => $toCollect,
            'missed7d'           => $missed,
            'revenue_previous7d' => $seesMoney ? $this->previousWeekRevenue($siteNow) : null,
            'new_customers'      => $wide && $can('minpin_manage_customers') ? $this->newCustomers($siteNow) : null,
            'totals'             => [
                'upcoming'      => $blind ? 0 : $this->bookings->count([
                    'status__in'             => self::SCHEDULED,
                    '__reservation_subquery' => ['start_gmt__gte' => $this->gmt($siteNow->setTime(0, 0))],
                ]),
                'services'      => $wide && $can('minpin_manage_services')
                    ? $this->services->count(['status' => 'published']) : null,
                'employees'     => $wide && $can('minpin_manage_employees') ? count($employees) : null,
                'working_today' => $wide && $can('minpin_manage_employees')
                    ? count(array_filter($employees, static fn (array $e): bool => ($e['hours'] ?? []) !== [])) : null,
                'customers'     => $wide && $can('minpin_manage_customers') ? $this->customers->count() : null,
            ],
            'setup'              => $wide && $can('minpin_manage_settings') ? $this->setup($employees) : null,
        ];
    }

    /**
     * The visits of the last seven site days that took somebody's time, from one range query, and
     * how many bookings of those days were cancelled or missed.
     *
     * @return array{array<string, list<Reservation>>, array<int, Booking>, array{cancelled: int, no_show: int}} visits by site day; their bookings; the lost ones
     */
    private function weekVisits(\DateTimeImmutable $siteNow): array
    {
        $reservations = $this->reservations->findAll([
            'start_gmt__gte' => $this->gmt($siteNow->modify('-6 days')->setTime(0, 0, 0)),
            'start_gmt__lte' => $this->gmt($siteNow->setTime(23, 59, 59)),
            'orderby'        => 'start_gmt',
            'order'          => 'asc',
        ]);
        $ids = [];
        foreach ($reservations as $reservation) {
            if ($reservation->getBookingId() > 0) {
                $ids[$reservation->getBookingId()] = true;
            }
        }
        $bookings = $ids === [] ? [] : $this->bookings->findByIds(array_keys($ids));

        $week = [];
        foreach ($reservations as $reservation) {
            $booking = $bookings[$reservation->getBookingId()] ?? null;
            $start   = $this->gmtToSite($reservation->getStartGmt());
            if ($booking instanceof Booking && $start !== null
                && in_array($booking->getStatus()->value, self::ON_THE_DAY, true)) {
                $week[$start->format('Y-m-d')][] = $reservation;
            }
        }

        $statuses = array_count_values(array_map(static fn (Booking $b): string => $b->getStatus()->value, $bookings));

        return [$week, $bookings, ['cancelled' => $statuses['cancelled'] ?? 0, 'no_show' => $statuses['no-show'] ?? 0]];
    }

    /**
     * @param array<string, list<Reservation>> $week
     * @return list<array{date: string, visits: int}>
     */
    private function visitsByDay(array $week, \DateTimeImmutable $siteNow): array
    {
        $days = [];
        for ($back = 6; $back >= 0; $back--) {
            $date   = $siteNow->modify("-{$back} days")->format('Y-m-d');
            $days[] = ['date' => $date, 'visits' => count($week[$date] ?? [])];
        }

        return $days;
    }

    /**
     * Published employees in their own order, then anyone else with a visit today. A scoped viewer
     * gets their own row, the people who work in their branches (hours there only) and the
     * colleagues of the visits they see, without those colleagues' hours.
     *
     * @param list<Reservation> $today
     * @return list<array{id: int, name: string, initials: string, day_off: bool|null, hours: list<array<string, int|null>>|null}>
     */
    private function people(BookingScope $scope, array $today, \DateTimeImmutable $siteNow): array
    {
        $names = [];
        if ($scope->isUnrestricted()) {
            foreach ($this->employees->findAll([
                'status'   => 'published',
                'orderby'  => 'sort_order',
                'order'    => 'asc',
                'per_page' => self::MAX_EMPLOYEES,
            ]) as $employee) {
                if ($employee instanceof Employee && $employee->getId() !== null) {
                    $names[$employee->getId()] = $employee->getName();
                }
            }
            $withHours = array_keys($names);
        } else {
            $withHours = array_values(array_unique(array_filter([
                $scope->linkedEmployeeId(),
                ...$this->schedules->getEmployeeIdsAtLocations($scope->locationIds(), $siteNow->format('Y-m-d')),
            ])));
        }

        $others = $withHours;
        foreach ($today as $reservation) {
            if ($reservation->getEmployeeId() > 0) {
                $others[] = $reservation->getEmployeeId();
            }
        }
        $others = array_values(array_diff(array_unique($others), array_keys($names)));
        $names += $others === [] ? [] : $this->labels->employeeLabels($others);

        // The viewer's own row first, then the order the visits come in.
        $order   = array_values(array_unique([...array_keys(array_diff_key($names, array_flip($others))), ...$others]));
        $entries = $this->schedules->getWorkingHoursBatch($withHours, $siteNow);

        $people = [];
        foreach ($order as $id) {
            if (!isset($names[$id])) {
                continue;
            }
            $day      = in_array($id, $withHours, true) ? DaySchedule::fromEntries($entries[$id] ?? []) : null;
            // null = every location: everyone's hours for an unrestricted viewer, one's own always.
            $places   = $scope->isUnrestricted() || $id === $scope->linkedEmployeeId() ? null : $scope->locationIds();
            $people[] = [
                'id'       => $id,
                'name'     => $names[$id],
                'initials' => $this->initials($names[$id]),
                'day_off'  => $day?->isDayOff(),
                'hours'    => $day === null ? null : array_map(
                    static fn (WorkingInterval $i): array => [
                        'start' => $i->startMin, 'end' => $i->endMin, 'location_id' => $i->locationId,
                    ],
                    $day->workingIntervals($places),
                ),
            ];
        }

        return $people;
    }

    /**
     * Minutes of working time today, and how many of them are taken by visits. Two visits at once
     * take the time once; time outside working hours is not counted, so booked never exceeds working.
     *
     * @param list<array{id: int, hours: list<array<string, int|null>>|null}> $people
     * @param list<Reservation> $today
     * @return array{int, int}|array{null, null}
     */
    private function bookedTime(array $people, array $today): array
    {
        $booked  = 0;
        $working = 0;
        foreach ($people as $person) {
            $open = array_fill(0, self::DAY_MINUTES + 1, false);
            foreach ($person['hours'] ?? [] as $hours) {
                for ($m = $hours['start']; $m < min($hours['end'], self::DAY_MINUTES); $m++) {
                    $open[$m] = true;
                }
            }
            $working += count(array_filter($open));
            $taken    = [];
            foreach ($today as $visit) {
                if ($visit->getEmployeeId() !== $person['id']) {
                    continue;
                }
                [$start, $end] = $this->minutes($visit);
                for ($m = $start; $m < $end; $m++) {
                    if ($open[$m]) {
                        $taken[$m] = true;
                    }
                }
            }
            $booked += count($taken);
        }

        return $working === 0 ? [null, null] : [$booked, $working];
    }

    /**
     * @param list<Reservation> $today
     * @param array<int, Booking> $bookings
     * @return list<array<string, mixed>>
     */
    private function visitRows(array $today, array $bookings): array
    {
        $services  = $this->serviceNames($today);
        $customers = $this->customerFallbackLabels(array_map(
            static fn (Reservation $r): Booking => $bookings[$r->getBookingId()],
            $today,
        ));

        $rows = [];
        foreach ($today as $visit) {
            [$start, $end] = $this->minutes($visit);
            $booking = $bookings[$visit->getBookingId()];
            $rows[]  = [
                'id'          => (int) $visit->getId(),
                'booking_id'  => $visit->getBookingId(),
                'employee_id' => $visit->getEmployeeId(),
                'location_id' => $visit->getLocationId(),
                'start'       => $start,
                'end'         => $end,
                'customer'    => $this->customerName($booking, $customers),
                'service'     => $services[$visit->getServiceId()] ?? "\u{2014}",
                'status'      => $booking->getStatus()->value,
            ];
        }

        return $rows;
    }

    /**
     * @param list<array{hours: list<array<string, int|null>>|null}> $employees
     * @param list<Reservation> $today
     * @return list<array{id: int, name: string}>
     */
    private function locations(array $employees, array $today): array
    {
        $ids = array_map(static fn (Reservation $r): ?int => $r->getLocationId(), $today);
        foreach ($employees as $employee) {
            foreach ($employee['hours'] ?? [] as $hours) {
                $ids[] = $hours['location_id'];
            }
        }
        $ids = array_values(array_unique(array_filter($ids)));

        $out = [];
        foreach ($ids === [] ? [] : $this->labels->locationLabels($ids) as $id => $name) {
            $out[] = ['id' => $id, 'name' => $name];
        }

        return $out;
    }

    /**
     * @param Booking[] $pending
     * @return list<array<string, mixed>>
     */
    private function waitingToConfirm(array $pending): array
    {
        $ids     = $this->bookingIds($pending);
        $visits  = $ids === [] ? [] : $this->reservations->findAllByBookingIds($ids);
        $first   = array_map(fn (array $list): ?Reservation => $this->firstReservationFrom($list), $visits);
        $names   = $this->serviceNames(array_values(array_filter($first)));
        $clients = $this->customerFallbackLabels($pending);

        $rows = [];
        foreach ($pending as $booking) {
            $rows[] = $this->waitingRow('confirm', $booking, $first[$booking->getId()] ?? null, $names, $clients, $booking->getTotal()->getAmount());
        }

        return $rows;
    }

    /**
     * Today's bookings with money still to take. Only today: an unpaid booking of next week is
     * not waiting for anyone yet, and the payment state is computed, so a wider search would
     * read the payments of the whole table. The rows are the first few, the sum is of them all.
     *
     * @param list<Reservation> $today
     * @param array<int, Booking> $bookings
     * @return array{list<array<string, mixed>>, array{bookings: int, amount: string}}
     */
    private function waitingToPay(array $today, array $bookings): array
    {
        $first = [];
        foreach ($today as $visit) {
            $status = $bookings[$visit->getBookingId()]->getStatus()->value;
            // A pending booking and one on hold already wait for a confirmation; a no-show owes nothing certain.
            if (in_array($status, ['confirmed', 'completed'], true)) {
                $first[$visit->getBookingId()] ??= $visit;
            }
        }

        $owed  = [];
        $total = '0';
        foreach ($first === [] ? [] : $this->payments->aggregateMany(array_keys($first)) as $id => $paid) {
            if (!in_array($paid->status, ['unpaid', 'partial'], true)) {
                continue;
            }
            $due = bcsub($bookings[$id]->getTotal()->getAmount(), $paid->netPaid, 2);
            if (bccomp($due, '0', 2) > 0) {
                $owed[$id] = $due;
                $total     = bcadd($total, $due, 2);
            }
        }

        $shown   = array_slice($owed, 0, self::WAITING_PER_KIND, true);
        $names   = $this->serviceNames(array_values(array_intersect_key($first, $shown)));
        $clients = $this->customerFallbackLabels(array_intersect_key($bookings, $shown));
        $rows    = [];
        foreach ($shown as $id => $due) {
            $rows[] = $this->waitingRow('unpaid', $bookings[$id], $first[$id], $names, $clients, $due);
        }

        return [$rows, ['bookings' => count($owed), 'amount' => $this->money->format($total)]];
    }

    /**
     * @param array<int, string> $services
     * @param array<int, string> $customers
     * @return array<string, mixed>
     */
    private function waitingRow(string $kind, Booking $booking, ?Reservation $visit, array $services, array $customers, string $amount): array
    {
        return [
            'kind'       => $kind,
            'booking_id' => $booking->getId(),
            'customer'   => $this->customerName($booking, $customers),
            'service'    => $visit === null ? "\u{2014}" : ($services[$visit->getServiceId()] ?? "\u{2014}"),
            'at'         => $this->isoUtc($visit?->getStartGmt()),
            'amount'     => $this->money->format($amount),
        ];
    }

    /** Net paid for the bookings made in the seven days before the week of `revenue7d`. */
    private function previousWeekRevenue(\DateTimeImmutable $siteNow): float
    {
        $ids = $this->bookingIds($this->bookings->findAll([
            'date_created_gmt__gte' => $this->gmt($siteNow->modify('-13 days')->setTime(0, 0, 0)),
            'date_created_gmt__lte' => $this->gmt($siteNow->modify('-7 days')->setTime(23, 59, 59)),
        ]));
        $total = 0.0;
        foreach ($ids === [] ? [] : $this->payments->aggregateMany($ids) as $paid) {
            $total += (float) $paid->netPaid;
        }

        return $total;
    }

    /** @return array{count: int, previous: int} */
    private function newCustomers(\DateTimeImmutable $siteNow): array
    {
        $since = fn (int $days): int => $this->customers->count([
            'created_at__gte' => $this->gmt($siteNow->modify("-{$days} days")->setTime(0, 0, 0)),
        ]);
        $week = $since(6);

        return ['count' => $week, 'previous' => max(0, $since(13) - $week)];
    }

    /**
     * The first-run steps, or null once there is a booking: the checks cost a search through the
     * site's pages, and a site that already takes bookings does not need them.
     *
     * @param list<array<string, mixed>> $employees
     * @return array{service: bool, employee: bool, hours: bool, form: bool}|null
     */
    private function setup(array $employees): ?array
    {
        if ($this->bookings->count() > 0) {
            return null;
        }

        // Someone without a service, or hours of someone else, does not let a customer book.
        $doers = array_intersect($this->links?->findBookableEmployeeIds() ?? [], array_column($employees, 'id'));

        return [
            'service'  => $this->services->count(['status' => 'published']) > 0,
            'employee' => $doers !== [],
            'hours'    => array_intersect($doers, $this->schedules->getEmployeeIdsWithSchedules()) !== [],
            'form'     => $this->formPlaced !== null && ($this->formPlaced)(),
        ];
    }

    /**
     * @param list<Reservation> $visits
     * @return array<int, string>
     */
    private function serviceNames(array $visits): array
    {
        return $this->labels->serviceLabels(array_values(array_unique(array_filter(array_map(
            static fn (Reservation $r): int => $r->getServiceId(),
            $visits,
        )))));
    }

    /** @return array{int, int} start and end of a visit in minutes of its site day */
    private function minutes(Reservation $visit): array
    {
        $start = $this->gmtToSite($visit->getStartGmt());
        $end   = $this->gmtToSite($visit->getEndGmt());
        if ($start === null) {
            return [0, 0];
        }
        $from = self::minuteOfDay($start);
        if ($end === null || $end <= $start) {
            return [$from, $from];
        }

        return [$from, $end->format('Y-m-d') === $start->format('Y-m-d') ? self::minuteOfDay($end) : self::DAY_MINUTES];
    }

    private static function minuteOfDay(\DateTimeImmutable $at): int
    {
        return (int) $at->format('G') * 60 + (int) $at->format('i');
    }

    private function gmt(\DateTimeImmutable $at): string
    {
        return $at->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
