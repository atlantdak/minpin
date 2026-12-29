<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Import;

use MinPin\Modules\Appointment\Import\SourceValues as V;

/**
 * MotoPress Appointment, 1.18 or newer, free or paid. Records are posts, customers have a table.
 * A booking holds one or more visits ("reservations"); each of them becomes a booking here.
 */
final class MotoPressSource implements ImportSource
{
    private const DAYS = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'];

    public function __construct(
        private readonly SourcePosts $posts,
        private readonly SourceTables $tables,
        private readonly string $currency,
        private readonly \DateTimeImmutable $today,
    ) {
    }

    public function key(): string
    {
        return 'motopress';
    }

    public function name(): string
    {
        return 'MotoPress Appointment';
    }

    public function isHere(): bool
    {
        return $this->tables->have(['customers']) && $this->posts->count('mpa_service') > 0;
    }

    public function currency(): ?string
    {
        return $this->currency !== '' ? $this->currency : null;
    }

    public function counts(): array
    {
        return [
            'services'  => $this->posts->count('mpa_service'),
            'employees' => $this->posts->count('mpa_employee'),
            'customers' => $this->tables->count('customers'),
            'bookings'  => $this->posts->count('mpa_reservation'),
        ];
    }

    public function catalog(): SourceCatalog
    {
        $services   = $this->posts->all('mpa_service');
        $employees  = $this->posts->all('mpa_employee');
        $schedules  = $this->posts->all('mpa_schedule');
        $meta       = $this->posts->meta(V::ids([...$services, ...$employees, ...$schedules], 'ID'), '_mpa_');
        $categories = $this->posts->terms('mpa_service_category');
        $category   = [];
        foreach ($categories as $term) {
            foreach ($term['posts'] as $id) {
                $category[$id] ??= $term['id'];
            }
        }
        $links = [];
        foreach ($services as $row) {
            $links = [...$links, ...self::links((int) $row['ID'], $meta[(int) $row['ID']])];
        }
        [$hours, $places] = $this->hours($schedules, $meta);

        return new SourceCatalog(
            categories: array_map(static fn (array $term): array => ['id' => $term['id'], 'name' => self::plain($term['name'])], $categories),
            locations: array_map(static fn (array $row): array => [
                'id' => (int) $row['ID'], 'name' => self::plain($row['post_title']), 'info' => (string) $row['post_content'], 'active' => $row['post_status'] === 'publish',
            ], $this->posts->all('mpa_location')),
            services: array_map(static function (array $row) use ($meta, $category): array {
                $id  = (int) $row['ID'];
                $one = static fn (string $name): string => self::one($meta[$id], $name);
                $min = max(1, (int) $one('min_capacity'));

                return [
                    'id'          => $id,
                    'title'       => self::plain($row['post_title']),
                    'description' => (string) $row['post_content'],
                    'category'    => $category[$id] ?? 0,
                    'minutes'     => (int) $one('duration'),
                    'before'      => (int) $one('buffer_time_before'),
                    'after'       => (int) $one('buffer_time_after'),
                    'price'       => V::money($one('price')),
                    'min'         => $min,
                    'max'         => max($min, (int) $one('max_capacity')),
                    'color'       => V::color($one('color')),
                    'active'      => $row['post_status'] === 'publish',
                    'deposit'     => in_array($one('deposit_type'), ['fixed', 'percentage'], true) ? [$one('deposit_type'), V::money($one('deposit_amount'))] : ['disabled', '0.00'],
                    // One booking takes the whole time there, however many people come.
                    'group'       => false,
                    'multiply'    => (bool) $one('multiply_price'),
                    'photo'       => self::photo($meta[$id]),
                    'notBefore'   => (int) $one('time_before_booking') ?: null,
                    'notAfter'    => (int) $one('max_advance_time_before_reservation') ?: null,
                    'notices'     => [$one('notification_notice_1'), $one('notification_notice_2')],
                ];
            }, $services),
            employees: array_map(static function (array $row) use ($meta): array {
                $id = (int) $row['ID'];

                return [
                    'id'     => $id,
                    'name'   => self::plain($row['post_title']),
                    'email'  => (string) (get_userdata((int) self::one($meta[$id], 'employee_wordpress_user'))->user_email ?? ''),
                    'phone'  => self::one($meta[$id], 'employee_phone'),
                    'bio'    => (string) $row['post_content'],
                    'color'  => '',
                    'photo'  => self::photo($meta[$id]),
                    'active' => $row['post_status'] === 'publish',
                ];
            }, $employees),
            links: $links,
            hours: $hours,
            places: $places,
        );
    }

    /**
     * Who does the service; an employee may have their own price, length and number of people.
     *
     * @param array<string, list<mixed>> $meta
     * @return list<array{service: int, employee: int, price: ?string, minutes: ?int, min: ?int, max: ?int}>
     */
    private static function links(int $service, array $meta): array
    {
        $own = [];
        foreach (self::rows($meta, 'variations') as $row) {
            $own[(int) ($row['employee'] ?? 0)] = $row;
        }
        $number = static fn (array $row, string $name): ?int => (int) ($row[$name] ?? 0) > 0 ? (int) $row[$name] : null;
        $people = is_array($meta['employees'][0] ?? null) ? $meta['employees'][0] : [];

        return array_map(static fn (int $id): array => [
            'service'  => $service,
            'employee' => $id,
            'price'    => is_numeric($own[$id]['price'] ?? '') ? V::money($own[$id]['price']) : null,
            'minutes'  => $number($own[$id] ?? [], 'duration'),
            'min'      => $number($own[$id] ?? [], 'min_capacity'),
            'max'      => $number($own[$id] ?? [], 'max_capacity'),
        ], array_values(array_unique(array_filter(array_map('intval', array_filter($people, 'is_scalar'))))));
    }

    /**
     * @param list<array<string, mixed>>             $schedules
     * @param array<int, array<string, list<mixed>>> $meta
     * @return array{0: list<array<string, mixed>>, 1: array<int, list<int>>} hours, and the places of every employee
     */
    private function hours(array $schedules, array $meta): array
    {
        $hours  = [];
        $places = [];
        foreach ($schedules as $row) {
            $own      = $meta[(int) $row['ID']];
            $employee = (int) self::one($own, 'employee');
            if ($employee === 0 || $row['post_status'] !== 'publish' || isset($places[$employee])) {
                continue; // The first schedule of an employee is the one that works there.
            }
            $main              = (int) self::one($own, 'main_location');
            $places[$employee] = $main > 0 ? [$main] : [];
            $common            = ['employee' => $employee, 'location' => $main ?: null];
            $week              = [];
            foreach (self::rows($own, 'timetable') as $period) {
                $day = array_search($period['day'] ?? '', self::DAYS, true);
                if ($day === false) {
                    continue;
                }
                $isWork = ($period['activity'] ?? 'work') === 'work';
                $week[] = [
                    'employee' => $employee,
                    'location' => $isWork ? ((int) ($period['location'] ?? 0) ?: $main) ?: null : null,
                    'day'      => $day,
                    'start'    => V::timeOfMinutes((int) ($period['start'] ?? 0)),
                    'end'      => V::timeOfMinutes((int) ($period['end'] ?? 0)),
                    'type'     => $isWork ? 'work' : 'break',
                ];
            }
            $work = array_filter($week, static fn (array $one): bool => $one['type'] === 'work');
            foreach ($week as $one) {
                // Lunch between two parts of a day is a gap already.
                $isInside = array_filter($work, static fn (array $part): bool => $part['day'] === $one['day'] && $part['start'] < $one['end'] && $part['end'] > $one['start']) !== [];
                if ($one['type'] === 'work' || $isInside) {
                    $hours[] = $one;
                }
            }
            foreach (self::lines($own, 'days_off') as $line) {
                foreach ($this->ahead($line) as [$from, $to]) {
                    $hours[] = ['employee' => $employee, 'location' => null, 'from' => $from, 'to' => $to, 'type' => 'day_off'];
                }
            }
            // "2027-01-25 - 2027-02-10, 10:00 - 14:00"
            foreach (self::lines($own, 'custom_workdays') as $line) {
                [$days, $time] = [...explode(', ', $line), ''];
                [$start, $end] = [...explode(' - ', $time), ''];
                foreach ($end !== '' ? $this->ahead($days) : [] as [$from, $to]) {
                    $hours[] = $common + ['from' => $from, 'to' => $to, 'start' => V::time($start), 'end' => self::end($end), 'type' => 'work'];
                }
            }
        }

        return [$hours, $places];
    }

    /** @return list<array{0: string, 1: string}> of "2027-01-25 - 2027-02-10" or one date, when it is not over */
    private function ahead(string $days): array
    {
        $ends = explode(' - ', trim($days));

        return V::daysOff($ends[0], $ends[1] ?? $ends[0], false, $this->today);
    }

    public function customers(int $after, int $limit): array
    {
        return array_map(static function (array $row): SourceCustomer {
            [$first, $last] = [...explode(' ', trim((string) $row['name']), 2), ''];

            return new SourceCustomer((int) $row['id'], $first, trim($last), (string) $row['email'], (string) $row['phone'], created: V::utc($row['date_registered'], new \DateTimeZone('UTC')));
        }, $this->tables->after('customers', $after, $limit));
    }

    public function bookings(int $after, int $limit): array
    {
        $visits   = $this->posts->after('mpa_reservation', $after, $limit);
        $parents  = V::ids($visits, 'post_parent');
        $bookings = $this->posts->byIds('mpa_booking', $parents);
        $payments = $this->posts->children('mpa_payment', $parents);
        // The rest of a booking may be outside of this portion.
        $together = $this->posts->children('mpa_reservation', $parents);
        $meta     = $this->posts->meta(array_values(array_unique([
            ...V::ids($visits, 'ID'), ...array_keys($bookings), ...V::ids(array_merge(...$payments), 'ID'), ...V::ids(array_merge(...$together), 'ID'),
        ])), '_mpa_');
        $price = static fn (array $row): float => (float) (self::one($meta[(int) $row['ID']], 'total_price') ?: self::one($meta[(int) $row['ID']], 'price'));

        return array_map(function (array $row) use ($bookings, $payments, $together, $meta, $price): SourceBooking {
            $id      = (int) $row['ID'];
            $parent  = (int) $row['post_parent'];
            $status  = ['confirmed' => 'confirmed', 'pending' => 'pending', 'cancelled' => 'cancelled'][$bookings[$parent]['post_status'] ?? ''] ?? null;
            $visit   = static fn (string $name): string => self::one($meta[$id], $name);
            $booking = static fn (string $name): string => self::one($meta[$parent] ?? [], $name);
            [$from, $to] = [...explode(' - ', $visit('service_time')), ''];
            $start = V::utc(trim($visit('date') . ' ' . $from), $this->today->getTimezone());
            $end   = V::utc(trim($visit('date') . ' ' . $to), $this->today->getTimezone());
            if ($status === null || $visit('date') === '' || $to === '' || $start === null || $end === null) {
                return new SourceBooking($id, null); // the customer did not finish it, or it was thrown away
            }
            if ($to === '00:00') {
                $end = V::utc((new \DateTimeImmutable($visit('date')))->modify('+1 day')->format('Y-m-d'), $this->today->getTimezone()) ?? $end;
            }

            $others = $together[$parent] ?? [$row];
            $paid   = ['completed' => 0.0, 'refunded' => 0.0];
            $with   = [];
            foreach ($payments[$parent] ?? [] as $payment) {
                if (isset($paid[$payment['post_status']])) {
                    $paid[$payment['post_status']] += (float) self::one($meta[(int) $payment['ID']], 'amount');
                    $with[] = self::one($meta[(int) $payment['ID']], 'gateway_id');
                }
            }
            $share = static fn (float $amount): string => V::money(V::share($amount, $price($row), array_sum(array_map($price, $others)), count($others)));
            // What the customer wrote in this booking when it is not what their card says.
            $written = array_filter([$booking('customer_name'), $booking('customer_email'), $booking('customer_phone')]);

            return new SourceBooking(
                $id,
                $status,
                customer: (int) $booking('customer_id'),
                service: (int) $visit('service'),
                employee: (int) $visit('employee'),
                location: (int) $visit('location'),
                start: $start,
                end: $end,
                people: max(1, (int) $visit('capacity')),
                total: V::money($price($row)),
                paid: $share($paid['completed'] + $paid['refunded']),
                refunded: $share($paid['refunded']),
                paidWith: implode(', ', array_unique(array_filter($with))),
                customerNotes: $booking('customer_notes'),
                staffNotes: implode(', ', $written),
                created: V::utc($bookings[$parent]['post_date_gmt'], new \DateTimeZone('UTC')),
            );
        }, $visits);
    }

    /** @param array<string, list<mixed>> $meta */
    private static function one(array $meta, string $name): string
    {
        return is_scalar($meta[$name][0] ?? null) ? (string) $meta[$name][0] : '';
    }

    /**
     * @param array<string, list<mixed>> $meta
     * @return list<array<string, mixed>>
     */
    private static function rows(array $meta, string $name): array
    {
        return is_array($meta[$name][0] ?? null) ? array_values(array_filter($meta[$name][0], 'is_array')) : [];
    }

    /**
     * One value for every line, or all of them in one.
     *
     * @param array<string, list<mixed>> $meta
     * @return list<string>
     */
    private static function lines(array $meta, string $name): array
    {
        $lines = [];
        foreach ($meta[$name] ?? [] as $value) {
            $lines = [...$lines, ...(is_array($value) ? array_values($value) : [$value])];
        }

        return array_values(array_filter($lines, static fn (mixed $line): bool => is_string($line) && $line !== ''));
    }

    /** Midnight as an end is the end of the day. */
    private static function end(string $time): string
    {
        return V::time($time) === '00:00:00' ? '24:00:00' : V::time($time);
    }

    /** @param array<string, list<mixed>> $meta */
    private static function photo(array $meta): string
    {
        return (string) (wp_get_attachment_url((int) self::one($meta, '_thumbnail_id')) ?: '');
    }

    private static function plain(mixed $title): string
    {
        return html_entity_decode((string) $title, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
