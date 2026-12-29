<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Import;

use MinPin\Modules\Appointment\Import\SourceValues as V;

/** LatePoint. Times of day and lengths are in minutes, week days from Monday (1) to Sunday (7). */
final class LatePointSource implements ImportSource
{
    public function __construct(private readonly SourceTables $tables, private readonly \DateTimeImmutable $today)
    {
    }

    public function key(): string
    {
        return 'latepoint';
    }

    public function name(): string
    {
        return 'LatePoint';
    }

    public function isHere(): bool
    {
        return $this->tables->have(['services', 'agents', 'bookings', 'customers', 'work_periods', 'orders', 'order_items', 'transactions']);
    }

    /** It keeps only the sign it writes before or after the amount. */
    public function currency(): ?string
    {
        return null;
    }

    public function counts(): array
    {
        return [
            'services'  => $this->tables->count('services'),
            'employees' => $this->tables->count('agents'),
            'customers' => $this->tables->count('customers'),
            'bookings'  => $this->tables->count('bookings'),
        ];
    }

    public function catalog(): SourceCatalog
    {
        $agents = $this->tables->all('agents');
        $links  = $this->tables->all('agents_services');
        $places = array_map(static fn (array $rows): array => array_values(array_unique(array_filter(V::ids($rows, 'location_id')))), V::groups($links, 'agent_id'));

        $offers = [];
        foreach ($links as $row) {
            $offers["{$row['service_id']} {$row['agent_id']}"] = ['service' => (int) $row['service_id'], 'employee' => (int) $row['agent_id'], 'price' => null];
        }

        return new SourceCatalog(
            categories: array_map(static fn (array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['name']], $this->tables->all('service_categories')),
            locations: array_map(static fn (array $row): array => [
                'id' => (int) $row['id'], 'name' => (string) $row['name'], 'address' => (string) $row['full_address'], 'active' => $row['status'] === 'active',
            ], $this->tables->all('locations')),
            services: array_map(static fn (array $row): array => [
                'id'          => (int) $row['id'],
                'title'       => (string) $row['name'],
                'description' => (string) $row['short_description'],
                'category'    => (int) $row['category_id'],
                'minutes'     => (int) $row['duration'],
                'before'      => (int) $row['buffer_before'],
                'after'       => (int) $row['buffer_after'],
                'price'       => V::money($row['charge_amount']),
                'min'         => (int) $row['capacity_min'],
                'max'         => (int) $row['capacity_max'],
                'color'       => V::color($row['bg_color']),
                'active'      => $row['status'] === 'active' && $row['visibility'] === 'visible',
                'deposit'     => (float) $row['deposit_amount'] > 0 && (int) $row['is_deposit_required'] === 1 ? ['fixed', V::money($row['deposit_amount'])] : ['disabled', '0.00'],
            ], $this->tables->all('services')),
            employees: array_map(static fn (array $row): array => [
                'id'     => (int) $row['id'],
                'name'   => trim("{$row['first_name']} {$row['last_name']}") ?: (string) $row['display_name'],
                'email'  => (string) $row['email'],
                'phone'  => (string) $row['phone'],
                'bio'    => (string) ($row['bio'] ?: $row['title']),
                'color'  => '',
                'photo'  => (string) (wp_get_attachment_url((int) $row['avatar_image_id']) ?: ''),
                'active' => $row['status'] === 'active',
            ], $agents),
            links: array_values($offers),
            hours: $this->hours(V::ids($agents, 'id'), $places),
            places: $places,
        );
    }

    /**
     * Rows for everyone are replaced by those of an employee, and rows for every branch by those of one.
     *
     * @param list<int>             $agents
     * @param array<int, list<int>> $places
     * @return list<array<string, mixed>>
     */
    private function hours(array $agents, array $places): array
    {
        // Hours of a single service have no place in the schedule of an employee.
        $rows = array_filter($this->tables->all('work_periods'), fn (array $row): bool => (int) $row['service_id'] === 0
            && ($row['custom_date'] === null || $row['custom_date'] >= $this->today->format('Y-m-d')));
        $days = [];
        foreach ($rows as $row) {
            $days[$row['custom_date'] ?? (int) $row['week_day'] % 7][] = $row;
        }

        $hours = [];
        foreach ($agents as $agent) {
            foreach ($places[$agent] ?? [0] as $place) {
                foreach ($days as $day => $all) {
                    $best = 0;
                    $own  = [];
                    foreach ($all as $row) {
                        [$a, $l] = [(int) $row['agent_id'], (int) $row['location_id']];
                        if (!in_array($a, [0, $agent], true) || !in_array($l, [0, $place], true)) {
                            continue;
                        }
                        $rank = 1 + ($a > 0 ? 2 : 0) + ($l > 0 ? 1 : 0);
                        if ($rank > $best) {
                            [$best, $own] = [$rank, []];
                        }
                        if ($rank === $best) {
                            $own[] = $row;
                        }
                    }
                    array_push($hours, ...self::day($agent, $place, $day, $own));
                }
            }
        }

        return $hours;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private static function day(int $agent, int $place, int|string $day, array $rows): array
    {
        $common = ['employee' => $agent, 'location' => $place ?: null] + (is_int($day) ? ['day' => $day] : ['from' => $day, 'to' => $day]);
        $hours  = [];
        foreach ($rows as $row) {
            if ((int) $row['end_time'] > (int) $row['start_time']) {
                $hours[] = $common + ['start' => V::timeOfMinutes((int) $row['start_time']), 'end' => V::timeOfMinutes((int) $row['end_time']), 'type' => 'work'];
            }
        }
        // From 0 to 0 on a date is a day off; on a week day there are simply no hours.
        return $hours === [] && $rows !== [] && is_string($day) ? [['location' => null, 'type' => 'day_off'] + $common] : $hours;
    }

    public function customers(int $after, int $limit): array
    {
        return array_map(static fn (array $row): SourceCustomer => new SourceCustomer(
            (int) $row['id'],
            (string) $row['first_name'],
            (string) $row['last_name'],
            (string) $row['email'],
            (string) $row['phone'],
            trim("{$row['notes']}\n{$row['admin_notes']}"),
            V::utc($row['created_at'], new \DateTimeZone('UTC')),
        ), $this->tables->after('customers', $after, $limit));
    }

    public function bookings(int $after, int $limit): array
    {
        $rows     = $this->tables->after('bookings', $after, $limit);
        $items    = V::byId($this->tables->where('order_items', 'id', V::ids($rows, 'order_item_id')));
        $orderIds = V::ids(array_values($items), 'order_id');
        $orders   = V::byId($this->tables->where('orders', 'id', $orderIds));
        $inOrder  = V::groups($this->tables->where('order_items', 'order_id', $orderIds), 'order_id');
        // The visits of a bundle share one item.
        $inItem   = V::groups($this->tables->where('bookings', 'order_item_id', array_keys($items)), 'order_item_id');
        $payments = $this->tables->where('transactions', 'order_id', $orderIds);
        $refunds  = $this->tables->have(['transaction_refunds'])
            ? V::groups($this->tables->where('transaction_refunds', 'transaction_id', V::ids($payments, 'id')), 'transaction_id')
            : [];
        $payments = V::groups($payments, 'order_id');
        $services = V::byId($this->tables->where('services', 'id', V::ids($rows, 'service_id')));

        return array_map(function (array $row) use ($items, $orders, $inOrder, $inItem, $payments, $refunds, $services): SourceBooking {
            $id     = (int) $row['id'];
            $status = [
                'approved' => 'confirmed', 'pending' => 'pending', 'payment_pending' => 'pending',
                'cancelled' => 'cancelled', 'no_show' => 'no-show', 'completed' => 'completed',
                // The owner may add statuses there.
            ][$row['status']] ?? 'pending';
            $start = $this->moment($row, 'start');
            $end   = $this->moment($row, 'end');
            if ($start === null || $end === null) {
                return new SourceBooking($id, null);
            }

            $total = (float) ($services[(int) $row['service_id']]['charge_amount'] ?? 0);
            $paid  = $refunded = 0.0;
            $with  = '';
            $item  = $items[(int) $row['order_item_id']] ?? null;
            $order = $orders[(int) ($item['order_id'] ?? 0)] ?? null;
            if ($item !== null) {
                $visits = count($inItem[(int) $item['id']] ?? [$row]);
                $total  = (float) $item['total'] / $visits;
                $others = $inOrder[(int) $item['order_id']] ?? [$item];
                $whole  = array_sum(array_map('floatval', array_column($others, 'total')));
                $share  = static fn (float $amount): float => V::share($amount, (float) $item['total'], $whole, count($others)) / $visits;
                foreach ($payments[(int) $item['order_id']] ?? [] as $payment) {
                    if ($payment['status'] === 'succeeded' && $payment['kind'] === 'capture') {
                        $paid     += $share((float) $payment['amount']);
                        $refunded += $share(array_sum(array_map('floatval', array_column($refunds[(int) $payment['id']] ?? [], 'amount'))));
                        $with      = (string) ($payment['processor'] ?: $payment['payment_method']);
                    }
                }
            }

            return new SourceBooking(
                $id,
                $status,
                customer: (int) $row['customer_id'],
                service: (int) $row['service_id'],
                employee: (int) $row['agent_id'],
                location: (int) $row['location_id'],
                start: $start,
                end: $end,
                people: max(1, (int) $row['total_attendees']),
                total: V::money($total),
                paid: V::money($paid),
                refunded: V::money(min($paid, $refunded)),
                paidWith: $with,
                customerNotes: (string) ($order['customer_comment'] ?? ''),
                created: V::utc($row['created_at'], new \DateTimeZone('UTC')),
            );
        }, $rows);
    }

    /**
     * Older versions wrote only the date and the minutes of the day.
     *
     * @param array<string, mixed> $row
     */
    private function moment(array $row, string $edge): ?string
    {
        $utc = V::utc($row["{$edge}_datetime_utc"] ?? '', new \DateTimeZone('UTC'));
        if ($utc !== null || ($row["{$edge}_date"] ?? $row['start_date'] ?? null) === null) {
            return $utc;
        }
        $minutes = (int) $row["{$edge}_time"];

        return V::utc(sprintf('%s %02d:%02d:00', $row["{$edge}_date"] ?? $row['start_date'], intdiv($minutes, 60) % 24, $minutes % 60), $this->today->getTimezone());
    }
}
