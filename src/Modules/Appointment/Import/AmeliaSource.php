<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Import;

use MinPin\Modules\Appointment\Import\SourceValues as V;

/** Amelia. Visits are in UTC, lengths in seconds, week days from Monday (1) to Sunday (7). */
final class AmeliaSource implements ImportSource
{
    private const DAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

    /** @param array<string, mixed> $settings the option of the plugin */
    public function __construct(
        private readonly SourceTables $tables,
        private readonly array $settings,
        private readonly \DateTimeImmutable $today,
    ) {
    }

    public function key(): string
    {
        return 'amelia';
    }

    public function name(): string
    {
        return 'Amelia';
    }

    public function isHere(): bool
    {
        return $this->tables->have(['services', 'users', 'appointments', 'customer_bookings', 'payments']);
    }

    public function currency(): ?string
    {
        return ((string) ($this->settings['payments']['currency'] ?? '')) ?: null;
    }

    public function counts(): array
    {
        return [
            'services'  => $this->tables->count('services'),
            'employees' => $this->tables->count('users', 'type', ['provider']),
            'customers' => $this->tables->count('users', 'type', ['customer']),
            'bookings'  => $this->tables->count('customer_bookings'),
        ];
    }

    public function catalog(): SourceCatalog
    {
        $employees = $this->tables->where('users', 'id', V::ids($this->providers(), 'id'));

        return new SourceCatalog(
            categories: array_map(static fn (array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['name']], $this->tables->all('categories')),
            locations: array_map(static fn (array $row): array => [
                'id'      => (int) $row['id'],
                'name'    => (string) $row['name'],
                'info'    => (string) $row['description'],
                'address' => (string) $row['address'],
                'phone'   => (string) $row['phone'],
                'lat'     => $row['latitude'] ?? null,
                'lng'     => $row['longitude'] ?? null,
                'active'  => $row['status'] === 'visible',
            ], $this->tables->all('locations')),
            services: array_map(static fn (array $row): array => [
                'id'          => (int) $row['id'],
                'title'       => (string) $row['name'],
                'description' => (string) $row['description'],
                'category'    => (int) $row['categoryId'],
                'minutes'     => intdiv((int) $row['duration'], 60),
                'before'      => intdiv((int) $row['timeBefore'], 60),
                'after'       => intdiv((int) $row['timeAfter'], 60),
                'price'       => V::money($row['price']),
                'min'         => (int) $row['minCapacity'],
                'max'         => (int) $row['maxCapacity'],
                'color'       => V::color($row['color']),
                'active'      => $row['status'] === 'visible' && (int) ($row['show'] ?? 1) === 1,
                'deposit'     => [in_array($row['depositPayment'] ?? '', ['fixed', 'percentage'], true) ? $row['depositPayment'] : 'disabled', V::money($row['deposit'] ?? 0)],
            ], $this->tables->all('services')),
            employees: array_map(static fn (array $row): array => [
                'id'     => (int) $row['id'],
                'name'   => trim("{$row['firstName']} {$row['lastName']}"),
                'email'  => (string) $row['email'],
                'phone'  => (string) $row['phone'],
                'bio'    => (string) ($row['description'] ?? ''),
                'color'  => '',
                'photo'  => (string) $row['pictureFullPath'],
                'active' => $row['status'] === 'visible',
            ], $employees),
            links: array_map(static fn (array $row): array => [
                'service'  => (int) $row['serviceId'],
                'employee' => (int) $row['userId'],
                'price'    => V::money($row['price']),
            ], $this->tables->all('providers_to_services')),
            hours: [...$this->week(V::ids($employees, 'id')), ...$this->dates()],
            places: array_map(static fn (array $rows): array => V::ids($rows, 'locationId'), V::groups($this->tables->all('providers_to_locations'), 'userId')),
        );
    }

    /** @return list<array<string, mixed>> */
    private function providers(): array
    {
        return array_values(array_filter($this->tables->all('users'), static fn (array $row): bool => $row['type'] === 'provider'));
    }

    /**
     * @param list<int> $employees
     * @return list<array<string, mixed>>
     */
    private function week(array $employees): array
    {
        $hours   = [];
        $days    = V::groups($this->tables->all('providers_to_weekdays'), 'userId');
        $periods = V::groups($this->tables->all('providers_to_periods'), 'weekDayId');
        $breaks  = V::groups($this->tables->all('providers_to_timeouts'), 'weekDayId');
        $places  = V::groups($this->tables->all('providers_to_periods_location'), 'periodId');
        foreach ($employees as $employee) {
            foreach ($days[$employee] ?? [] as $row) {
                $day = (int) $row['dayIndex'] % 7;
                // A day without periods is worked from its start to its end.
                foreach ($periods[(int) $row['id']] ?? [$row + ['weekDayId' => 0]] as $period) {
                    $place   = $period['weekDayId'] === 0 ? 0 : (int) ($places[(int) $period['id']][0]['locationId'] ?? $period['locationId'] ?? 0);
                    $hours[] = self::span($employee, $period['startTime'], $period['endTime'], 'work', $place) + ['day' => $day];
                }
                foreach ($breaks[(int) $row['id']] ?? [] as $break) {
                    $hours[] = self::span($employee, $break['startTime'], $break['endTime'], 'break') + ['day' => $day];
                }
            }
            if (!isset($days[$employee])) {
                array_push($hours, ...$this->companyWeek($employee));
            }
        }

        return $hours;
    }

    /** @return list<array<string, mixed>> the hours of the company, for an employee without own ones */
    private function companyWeek(int $employee): array
    {
        $hours = [];
        foreach ((array) ($this->settings['weekSchedule'] ?? []) as $row) {
            $day = array_search($row['day'] ?? '', self::DAYS, true);
            if ($day === false || count($row['time'] ?? []) !== 2 || $row['time'][0] === null) {
                continue;
            }
            foreach (($row['periods'] ?? []) ?: [$row] as $period) {
                $hours[] = self::span($employee, $period['time'][0], $period['time'][1], 'work') + ['day' => $day];
            }
            foreach ($row['breaks'] ?? [] as $break) {
                $hours[] = self::span($employee, $break['time'][0], $break['time'][1], 'break') + ['day' => $day];
            }
        }

        return $hours;
    }

    /** @return list<array<string, mixed>> days off and special days that are still ahead */
    private function dates(): array
    {
        $hours = [];
        foreach ($this->tables->all('providers_to_daysoff') as $row) {
            if (($row['type'] ?? 'dayOff') === 'dayOff') {
                foreach (V::daysOff((string) $row['startDate'], (string) $row['endDate'], (int) $row['repeat'] === 1, $this->today) as [$from, $to]) {
                    $hours[] = ['employee' => (int) $row['userId'], 'location' => null, 'from' => $from, 'to' => $to, 'type' => 'day_off'];
                }
            }
        }
        foreach ((array) ($this->settings['daysOff'] ?? []) as $row) {
            foreach (V::daysOff((string) ($row['startDate'] ?? ''), (string) ($row['endDate'] ?? ''), (bool) ($row['repeat'] ?? false), $this->today) as [$from, $to]) {
                $hours[] = ['employee' => 0, 'location' => null, 'from' => $from, 'to' => $to, 'type' => 'day_off'];
            }
        }
        $periods = V::groups($this->tables->all('providers_to_specialdays_periods'), 'specialDayId');
        foreach ($this->tables->all('providers_to_specialdays') as $row) {
            foreach (V::daysOff((string) $row['startDate'], (string) $row['endDate'], false, $this->today) as [$from, $to]) {
                foreach ($periods[(int) $row['id']] ?? [] as $period) {
                    $hours[] = self::span((int) $row['userId'], $period['startTime'], $period['endTime'], 'work', (int) $period['locationId']) + ['from' => $from, 'to' => $to];
                }
            }
        }

        return $hours;
    }

    /** @return array{employee: int, location: ?int, start: string, end: string, type: string} */
    private static function span(int $employee, mixed $start, mixed $end, string $type, int $place = 0): array
    {
        return ['employee' => $employee, 'location' => $place ?: null, 'start' => V::time($start), 'end' => V::time($end), 'type' => $type];
    }

    public function customers(int $after, int $limit): array
    {
        return array_map(static fn (array $row): SourceCustomer => new SourceCustomer(
            (int) $row['id'],
            (string) $row['firstName'],
            (string) $row['lastName'],
            (string) $row['email'],
            (string) $row['phone'],
            (string) $row['note'],
        ), $this->nextCustomers($after, $limit));
    }

    /** @return list<array<string, mixed>> */
    private function nextCustomers(int $after, int $limit): array
    {
        $found = [];
        do {
            $rows  = $this->tables->after('users', $after, $limit);
            $after = (int) (end($rows)['id'] ?? 0);
            array_push($found, ...array_filter($rows, static fn (array $row): bool => $row['type'] === 'customer'));
        } while (count($rows) === $limit && count($found) < $limit);

        return array_slice($found, 0, $limit);
    }

    public function bookings(int $after, int $limit): array
    {
        $rows     = $this->tables->after('customer_bookings', $after, $limit);
        $ids      = V::ids($rows, 'id');
        $visits   = V::byId($this->tables->where('appointments', 'id', V::ids($rows, 'appointmentId')));
        $extras   = V::groups($this->tables->where('customer_bookings_to_extras', 'customerBookingId', $ids), 'customerBookingId');
        $payments = V::groups($this->tables->where('payments', 'customerBookingId', $ids), 'customerBookingId');
        $coupons  = V::byId($this->tables->where('coupons', 'id', V::ids($rows, 'couponId')));

        return array_map(static function (array $row) use ($visits, $extras, $payments, $coupons): SourceBooking {
            $id    = (int) $row['id'];
            $visit = $visits[(int) $row['appointmentId']] ?? null;
            // A cancelled visit cancels everyone in it. An event has no appointment.
            $status = [
                'approved' => 'confirmed', 'pending' => 'pending', 'canceled' => 'cancelled', 'rejected' => 'cancelled', 'no-show' => 'no-show',
            ][in_array($visit['status'] ?? '', ['canceled', 'rejected'], true) ? 'canceled' : $row['status']] ?? null;
            if ($visit === null || $status === null) {
                return new SourceBooking($id, null);
            }

            $people = max(1, (int) $row['persons']);
            $total  = (float) $row['price'] * ((int) ($row['aggregatedPrice'] ?? 1) === 1 ? $people : 1);
            foreach ($extras[$id] ?? [] as $extra) {
                $total += (float) $extra['price'] * (int) $extra['quantity'] * ((int) ($extra['aggregatedPrice'] ?? 1) === 1 ? $people : 1);
            }
            if (isset($coupons[(int) $row['couponId']])) {
                $coupon = $coupons[(int) $row['couponId']];
                $total -= $total * (float) $coupon['discount'] / 100 + (float) $coupon['deduction'];
            }
            // Part of a package: it is paid for there.
            $total = (int) ($row['packageCustomerServiceId'] ?? 0) > 0 ? 0.0 : $total;

            $paid = $refunded = 0.0;
            $with = '';
            foreach ($payments[$id] ?? [] as $payment) {
                if (in_array($payment['status'], ['paid', 'partiallyPaid', 'refunded'], true)) {
                    $paid     += (float) $payment['amount'];
                    $refunded += $payment['status'] === 'refunded' ? (float) $payment['amount'] : 0.0;
                    $with      = (string) $payment['gateway'];
                }
            }

            return new SourceBooking(
                $id,
                $status,
                customer: (int) $row['customerId'],
                service: (int) $visit['serviceId'],
                employee: (int) $visit['providerId'],
                location: (int) $visit['locationId'],
                start: (string) $visit['bookingStart'],
                end: (string) $visit['bookingEnd'],
                people: $people,
                total: V::money($total),
                paid: V::money($paid),
                refunded: V::money($refunded),
                paidWith: $with,
                staffNotes: (string) $visit['internalNotes'],
                created: V::utc($row['created'] ?? '', new \DateTimeZone('UTC')),
            );
        }, $rows);
    }
}
