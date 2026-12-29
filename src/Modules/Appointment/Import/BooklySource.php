<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Import;

use MinPin\Modules\Appointment\Import\SourceValues as V;

/** Bookly. Visits are in the time of the site, lengths in seconds, week days from Sunday (1) to Saturday (7). */
final class BooklySource implements ImportSource
{
    /** Works on this date in spite of a day off of every year. */
    private const HOLIDAY_EXCEPTION = 2;

    public function __construct(
        private readonly SourceTables $tables,
        private readonly ?string $currency,
        private readonly \DateTimeImmutable $today,
    ) {
    }

    public function key(): string
    {
        return 'bookly';
    }

    public function name(): string
    {
        return 'Bookly';
    }

    public function isHere(): bool
    {
        return $this->tables->have(['services', 'staff', 'appointments', 'customer_appointments', 'payments']);
    }

    public function currency(): ?string
    {
        return $this->currency;
    }

    public function counts(): array
    {
        return [
            'services'  => $this->tables->count('services', 'type', ['simple']),
            'employees' => $this->tables->count('staff'),
            'customers' => $this->tables->count('customers'),
            'bookings'  => $this->tables->count('customer_appointments'),
        ];
    }

    public function catalog(): SourceCatalog
    {
        // A compound service or a package is a set of simple ones, and its visits are of those.
        $services = array_values(array_filter($this->tables->all('services'), static fn (array $row): bool => $row['type'] === 'simple'));

        return new SourceCatalog(
            categories: array_map(static fn (array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['name']], $this->tables->all('categories')),
            // Branches are a paid add-on of it.
            locations: $this->tables->have(['locations']) ? array_map(static fn (array $row): array => [
                'id' => (int) $row['id'], 'name' => (string) $row['name'], 'info' => (string) ($row['info'] ?? ''), 'active' => true,
            ], $this->tables->all('locations')) : [],
            services: array_map(static fn (array $row): array => [
                'id'          => (int) $row['id'],
                'title'       => (string) $row['title'],
                'description' => (string) $row['info'],
                'category'    => (int) $row['category_id'],
                'minutes'     => intdiv((int) $row['duration'], 60),
                'before'      => intdiv((int) $row['padding_left'], 60),
                'after'       => intdiv((int) $row['padding_right'], 60),
                'price'       => V::money($row['price']),
                'min'         => (int) $row['capacity_min'],
                'max'         => (int) $row['capacity_max'],
                'color'       => V::color($row['color']),
                'active'      => $row['visibility'] === 'public',
                'deposit'     => self::deposit((string) $row['deposit']),
            ], $services),
            employees: array_map(static fn (array $row): array => [
                'id'     => (int) $row['id'],
                'name'   => (string) $row['full_name'],
                'email'  => (string) $row['email'],
                'phone'  => (string) $row['phone'],
                'bio'    => (string) $row['info'],
                'color'  => V::color($row['color']),
                'photo'  => (string) (wp_get_attachment_url((int) $row['attachment_id']) ?: ''),
                'active' => $row['visibility'] === 'public',
            ], $this->tables->all('staff')),
            links: array_map(static fn (array $row): array => [
                'service'  => (int) $row['service_id'],
                'employee' => (int) $row['staff_id'],
                'price'    => V::money($row['price']),
            ], $this->tables->all('staff_services')),
            hours: [...$this->week(), ...$this->daysOff()],
        );
    }

    /**
     * "100%" is the whole price, so there is no deposit.
     *
     * @return array{0: string, 1: string}
     */
    private static function deposit(string $deposit): array
    {
        $amount = V::money($deposit);
        if ((float) $amount <= 0 || (float) $amount >= 100 && str_ends_with($deposit, '%')) {
            return ['disabled', '0.00'];
        }

        return [str_ends_with($deposit, '%') ? 'percentage' : 'fixed', $amount];
    }

    /** @return list<array<string, mixed>> */
    private function week(): array
    {
        $hours  = [];
        $breaks = V::groups($this->tables->all('schedule_item_breaks'), 'staff_schedule_item_id');
        foreach ($this->tables->all('staff_schedule_items') as $row) {
            if ($row['start_time'] === null || $row['end_time'] === null) {
                continue; // a day off
            }
            $common  = ['employee' => (int) $row['staff_id'], 'location' => (int) ($row['location_id'] ?? 0) ?: null, 'day' => (int) $row['day_index'] - 1];
            $hours[] = $common + ['start' => V::time($row['start_time']), 'end' => V::time($row['end_time']), 'type' => 'work'];
            foreach ($breaks[(int) $row['id']] ?? [] as $break) {
                $hours[] = $common + ['start' => V::time($break['start_time']), 'end' => V::time($break['end_time']), 'type' => 'break'];
            }
        }

        return $hours;
    }

    /** @return list<array<string, mixed>> days off of the company are kept for each employee too, so only those are read */
    private function daysOff(): array
    {
        $rows    = array_filter($this->tables->all('holidays'), static fn (array $row): bool => (int) $row['staff_id'] > 0);
        $working = [];
        foreach ($rows as $row) {
            if ((int) $row['repeat_event'] === self::HOLIDAY_EXCEPTION) {
                $working["{$row['staff_id']} {$row['date']}"] = true;
            }
        }
        $hours = [];
        foreach ($rows as $row) {
            if ((int) $row['repeat_event'] === self::HOLIDAY_EXCEPTION) {
                continue;
            }
            foreach (V::daysOff((string) $row['date'], (string) $row['date'], (int) $row['repeat_event'] === 1, $this->today) as [$from, $to]) {
                if (!isset($working["{$row['staff_id']} {$from}"])) {
                    $hours["{$row['staff_id']} {$from}"] = ['employee' => (int) $row['staff_id'], 'location' => null, 'from' => $from, 'to' => $to, 'type' => 'day_off'];
                }
            }
        }

        return array_values($hours);
    }

    public function customers(int $after, int $limit): array
    {
        return array_map(function (array $row): SourceCustomer {
            $first = (string) $row['first_name'];
            $last  = (string) $row['last_name'];

            return new SourceCustomer(
                (int) $row['id'],
                $first === '' && $last === '' ? (string) $row['full_name'] : $first,
                $last,
                (string) $row['email'],
                (string) $row['phone'],
                (string) $row['notes'],
                V::utc($row['created_at'], $this->today->getTimezone()),
            );
        }, $this->tables->after('customers', $after, $limit));
    }

    public function bookings(int $after, int $limit): array
    {
        $rows     = $this->tables->after('customer_appointments', $after, $limit);
        $visits   = V::byId($this->tables->where('appointments', 'id', V::ids($rows, 'appointment_id')));
        $payments = V::byId($this->tables->where('payments', 'id', V::ids($rows, 'payment_id')));
        // One payment may be for several visits, some of them outside of this portion.
        $together = $this->tables->where('customer_appointments', 'payment_id', array_keys($payments));
        $visits  += V::byId($this->tables->where('appointments', 'id', V::ids($together, 'appointment_id')));
        $services = V::byId($this->tables->where('services', 'id', V::ids($visits, 'service_id')));
        $prices   = [];
        foreach ($this->tables->where('staff_services', 'service_id', array_keys($services)) as $row) {
            $prices["{$row['service_id']} {$row['staff_id']}"] ??= (float) $row['price'];
        }
        $price = static function (array $row) use ($visits, $services, $prices): float {
            $visit = $visits[(int) $row['appointment_id']] ?? [];
            $one   = $visit['custom_service_price'] ?? $prices[($visit['service_id'] ?? 0) . ' ' . ($visit['staff_id'] ?? 0)] ?? $services[(int) ($visit['service_id'] ?? 0)]['price'] ?? 0;

            return (float) $one * max(1, (int) $row['number_of_persons']) * max(1, (int) $row['units']);
        };
        $together = V::groups($together, 'payment_id');
        $zone     = $this->today->getTimezone();

        return array_map(static function (array $row) use ($visits, $payments, $together, $price, $zone): SourceBooking {
            $id     = (int) $row['id'];
            $visit  = $visits[(int) $row['appointment_id']] ?? [];
            $status = [
                'approved' => 'confirmed', 'pending' => 'pending', 'cancelled' => 'cancelled', 'rejected' => 'cancelled', 'done' => 'completed',
            ][$row['status']] ?? null;
            $start = V::utc($visit['start_date'] ?? '', $zone);
            $end   = V::utc($visit['end_date'] ?? '', $zone);
            if ($status === null || $start === null || $end === null) {
                return new SourceBooking($id, null); // on the waiting list, or a task without a time
            }

            $total   = $price($row);
            $payment = $payments[(int) $row['payment_id']] ?? null;
            $paid    = 0.0;
            if ($payment !== null) {
                $others = $together[(int) $payment['id']] ?? [$row];
                $share  = static fn (float $amount): float => V::share($amount, $price($row), array_sum(array_map($price, $others)), count($others));
                $total  = $share((float) $payment['total']);
                $paid   = in_array($payment['status'], ['completed', 'refunded'], true) ? $share((float) $payment['paid'] + (float) ($payment['child_paid'] ?? 0)) : 0.0;
            }

            return new SourceBooking(
                $id,
                $status,
                customer: (int) $row['customer_id'],
                service: (int) $visit['service_id'],
                employee: (int) $visit['staff_id'],
                location: (int) ($visit['location_id'] ?? 0),
                start: $start,
                end: gmdate('Y-m-d H:i:s', (int) strtotime($end . ' UTC') + (int) ($visit['extras_duration'] ?? 0)),
                people: max(1, (int) $row['number_of_persons']),
                total: V::money($total),
                paid: V::money($paid),
                refunded: V::money(($payment['status'] ?? '') === 'refunded' ? $paid : 0),
                paidWith: (string) ($payment['type'] ?? ''),
                customerNotes: (string) $row['notes'],
                staffNotes: (string) $visit['internal_note'],
                created: V::utc($row['created_at'], $zone),
            );
        }, $rows);
    }
}
