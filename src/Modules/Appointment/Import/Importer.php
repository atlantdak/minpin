<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Import;

use MinPin\Core\Contracts\DataStoreInterface;
use MinPin\Core\Database\TransactionRunner;
use MinPin\Core\Identity\IdentityHasher;
use MinPin\Core\Identity\PhoneNormalizer;
use MinPin\Modules\Appointment\Repositories\ScheduleRepository;

/**
 * Moves the records of another booking plugin here, a portion at a time. The other plugin is not changed.
 *
 * Rows are written straight into the tables: nobody gets an email, a webhook or an SMS about a booking
 * that was made long ago.
 */
class Importer
{
    private const CUSTOMERS = 200;
    private const BOOKINGS  = 100;
    /** A payment without a gateway: the money cannot be sent back from here. */
    private const GATEWAY = 'manual';

    /** @param \DateTimeImmutable $now in the time zone of the site */
    public function __construct(
        private readonly DataStoreInterface $store,
        private readonly TransactionRunner $tx,
        private readonly \DateTimeImmutable $now,
        private readonly string $currency,
        private readonly string $country,
        private readonly string $siteName,
        private readonly PhoneNormalizer $phones = new PhoneNormalizer(),
        private readonly IdentityHasher $hasher = new IdentityHasher(),
    ) {
    }

    /** One portion: the catalog, then customers, then bookings. False when there was nothing left to move. */
    public function step(ImportSource $source): bool
    {
        $done = new ImportedRecords($this->store, $source->key());

        return (bool) $this->tx->run(fn (): bool => $this->catalog($source, $done) || $this->customers($source, $done) || $this->bookings($source, $done));
    }

    private function catalog(ImportSource $source, ImportedRecords $done): bool
    {
        $counts = $done->counts();
        $isNew  = !isset($counts['employee']);
        $catalog = $source->catalog();
        $known  = [];
        foreach (['category', 'location', 'service', 'employee'] as $kind) {
            $known[$kind] = $done->of($kind);
        }
        $services  = array_filter($catalog->services, static fn (array $row): bool => !isset($known['service'][$row['id']]));
        $employees = array_filter($catalog->employees, static fn (array $row): bool => !isset($known['employee'][$row['id']]));
        if ($services === [] && $employees === []) {
            return false;
        }

        $ids = $known;
        $add = function (string $kind, int $sourceId, string $table, array $row) use (&$ids, $done): void {
            $ids[$kind][$sourceId] = $this->store->insert($table, $row);
            $done->add($kind, $sourceId, $ids[$kind][$sourceId]);
        };
        foreach ($catalog->categories as $i => $row) {
            if (!isset($ids['category'][$row['id']])) {
                $add('category', $row['id'], 'minpin_service_categories', ['name' => self::cut($row['name'], 200), 'sort_order' => $i]);
            }
        }
        foreach ($catalog->locations as $i => $row) {
            if (!isset($ids['location'][$row['id']])) {
                $add('location', $row['id'], 'minpin_locations', [
                    'name'       => self::cut($row['name'], 200) ?: $this->siteName,
                    'info'       => self::text($row['info'] ?? ''),
                    'address'    => self::text($row['address'] ?? ''),
                    'phone'      => self::cut($row['phone'] ?? '', 50),
                    'lat'        => $row['lat'] ?? null,
                    'lng'        => $row['lng'] ?? null,
                    'status'     => self::status($row['active']),
                    'sort_order' => $i,
                ]);
            }
        }
        $main = $this->mainLocation($catalog, $ids['location']);

        foreach ($catalog->services as $i => $row) {
            if (isset($ids['service'][$row['id']])) {
                continue;
            }
            $add('service', $row['id'], 'minpin_services', [
                'title'                 => self::cut($row['title'], 200),
                'description'           => self::text($row['description']),
                'category_id'           => $ids['category'][$row['category']] ?? null,
                'duration'              => max(1, $row['minutes']),
                'buffer_time_before'    => $row['before'],
                'buffer_time_after'     => $row['after'],
                'price'                 => $row['price'],
                'min_capacity'          => max(1, $row['min']),
                'max_capacity'          => max(1, $row['min'], $row['max']),
                'is_group_service'      => ($row['group'] ?? $row['max'] > 1) ? 1 : 0,
                'multiply_price'        => ($row['multiply'] ?? true) ? 1 : 0,
                'image_url'             => ($row['photo'] ?? '') !== '' ? self::cut(esc_url_raw($row['photo']), 500) : null,
                'time_before_booking'   => $row['notBefore'] ?? null,
                'max_advance_booking'   => $row['notAfter'] ?? null,
                'deposit_type'          => $row['deposit'][0] ?? 'disabled',
                'deposit_amount'        => $row['deposit'][1] ?? '0.00',
                'status'                => self::status($row['active']),
                'sort_order'            => $i,
                'notification_notice_1' => self::text($row['notices'][0] ?? ''),
                'notification_notice_2' => self::text($row['notices'][1] ?? ''),
            ] + ($row['color'] !== '' ? ['color' => $row['color']] : []));
        }
        foreach ($catalog->employees as $i => $row) {
            if (isset($ids['employee'][$row['id']])) {
                continue;
            }
            $add('employee', $row['id'], 'minpin_employees', [
                'name'                => self::cut($row['name'], 200),
                'email'               => self::cut($row['email'], 255),
                'phone'               => self::cut($row['phone'], 50),
                'bio'                 => self::text($row['bio']),
                'avatar_url'          => self::cut(esc_url_raw($row['photo']), 500),
                'status'              => self::status($row['active']),
                'default_location_id' => $ids['location'][$catalog->places[$row['id']][0] ?? 0] ?? $main,
                'sort_order'          => $i,
            ] + ($row['color'] !== '' ? ['color' => $row['color']] : []));
        }

        $services = array_column($catalog->services, null, 'id');
        foreach ($catalog->links as $row) {
            $isKnown = isset($known['service'][$row['service']], $known['employee'][$row['employee']]);
            if ($isKnown || !isset($ids['service'][$row['service']], $ids['employee'][$row['employee']])) {
                continue;
            }
            $this->store->insert('minpin_service_employees', [
                'service_id'     => $ids['service'][$row['service']],
                'employee_id'    => $ids['employee'][$row['employee']],
                'price_override' => $row['price'] === $services[$row['service']]['price'] ? null : $row['price'],
            ] + array_filter([
                'duration_override'     => self::own($row['minutes'] ?? null, $services[$row['service']]['minutes']),
                'min_capacity_override' => self::own($row['min'] ?? null, $services[$row['service']]['min']),
                'max_capacity_override' => self::own($row['max'] ?? null, $services[$row['service']]['max']),
            ]));
        }
        $this->hours($catalog, $ids, $known['employee'], $main, $isNew);

        return true;
    }

    /**
     * The branch for those who have none: MinPin counts free time at a branch.
     *
     * @param array<int, int> $ids
     */
    private function mainLocation(SourceCatalog $catalog, array $ids): int
    {
        foreach ([...array_filter($catalog->locations, static fn (array $row): bool => $row['active']), ...$catalog->locations] as $row) {
            return $ids[$row['id']];
        }
        $own = $this->store->rawQueryOrFail("SELECT id FROM {$this->store->tableName('minpin_locations')} WHERE status = %s ORDER BY sort_order, id LIMIT 1", ['published']);

        return $own !== [] ? (int) $own[0]['id'] : $this->store->insert('minpin_locations', ['name' => self::cut($this->siteName, 200), 'info' => '']);
    }

    /**
     * @param array<string, array<int, int>> $ids
     * @param array<int, int>                $known employees who have their hours here already
     */
    private function hours(SourceCatalog $catalog, array $ids, array $known, int $main, bool $isNew): void
    {
        $taken = [];
        foreach ($catalog->hours as $row) {
            $isForAll = $row['employee'] === 0;
            if ($isForAll ? !$isNew : isset($known[$row['employee']]) || !isset($ids['employee'][$row['employee']])) {
                continue;
            }
            $isWork = $row['type'] === 'work';
            $place  = $ids['location'][$row['location'] ?? 0] ?? null;
            if ($isWork) {
                $place ??= $ids['location'][$catalog->places[$row['employee']][0] ?? 0] ?? $main;
                if ($row['start'] >= $row['end']) {
                    continue;
                }
                // Nobody works at two branches at the same time.
                $day = $row['employee'] . ' ' . ($row['day'] ?? "{$row['from']} {$row['to']}");
                foreach ($taken[$day] ?? [] as [$start, $end]) {
                    if ($row['start'] < $end && $row['end'] > $start) {
                        continue 2;
                    }
                }
                $taken[$day][] = [$row['start'], $row['end']];
            }
            $this->store->insert('minpin_schedules', [
                'employee_id' => $isForAll ? ScheduleRepository::EVERYONE : $ids['employee'][$row['employee']],
                'location_id' => $place,
                'day_of_week' => $row['day'] ?? null,
                'start_date'  => $row['from'] ?? null,
                'end_date'    => $row['to'] ?? null,
                'start_time'  => $row['start'] ?? null,
                'end_time'    => $row['end'] ?? null,
                'type'        => $row['type'],
            ]);
        }
    }

    private function customers(ImportSource $source, ImportedRecords $done): bool
    {
        $customers = $source->customers($done->last('customer'), self::CUSTOMERS);
        foreach ($customers as $customer) {
            $done->add('customer', $customer->id, $this->customer($customer));
        }

        return $customers !== [];
    }

    /** Someone known here by the email, or without one by the phone, stays as they are. */
    private function customer(SourceCustomer $customer): int
    {
        $email = is_email($customer->email) ? strtolower($customer->email) : '';
        $phone = $this->phones->normalize($customer->phone, $this->country);
        $table = $this->store->tableName('minpin_customers');
        $known = match (true) {
            $email !== ''   => $this->store->rawQueryOrFail("SELECT id FROM {$table} WHERE email = %s AND is_erased = 0 ORDER BY id LIMIT 1", [$email]),
            $phone !== null => $this->store->rawQueryOrFail("SELECT id FROM {$table} WHERE phone_e164 = %s AND is_erased = 0 ORDER BY id LIMIT 1", [$phone]),
            default         => [],
        };
        if ($known !== []) {
            return (int) $known[0]['id'];
        }

        return $this->store->insert('minpin_customers', [
            'first_name'    => self::cut($customer->firstName, 100),
            'last_name'     => self::cut($customer->lastName, 100),
            'email'         => $email !== '' ? $email : null,
            'phone'         => self::cut($customer->phone, 50),
            'phone_e164'    => $phone,
            'identity_hash' => $this->hasher->hash($email, $phone),
            'notes'         => self::text($customer->notes),
        ] + ($customer->created !== null ? ['created_at' => $customer->created] : []));
    }

    private function bookings(ImportSource $source, ImportedRecords $done): bool
    {
        $bookings = $source->bookings($done->last('booking'), self::BOOKINGS);
        if ($bookings === []) {
            return false;
        }
        $ids = [
            'service'  => $done->of('service'),
            'employee' => $done->of('employee'),
            'location' => $done->of('location'),
            'customer' => $done->of('customer', array_map(static fn (SourceBooking $booking): int => $booking->customer, $bookings)),
        ];
        $services  = $this->rows('minpin_services', array_map(static fn (SourceBooking $booking): int => $ids['service'][$booking->service] ?? 0, $bookings));
        $employees = $this->rows('minpin_employees', array_map(static fn (SourceBooking $booking): int => $ids['employee'][$booking->employee] ?? 0, $bookings));
        $customers = $this->rows('minpin_customers', array_values($ids['customer']));
        foreach ($bookings as $booking) {
            $service  = $services[$ids['service'][$booking->service] ?? 0] ?? null;
            $employee = $employees[$ids['employee'][$booking->employee] ?? 0] ?? null;
            $isWhole  = $booking->status !== null && $service !== null && $employee !== null && $booking->end > $booking->start;
            $done->add('booking', $booking->id, !$isWhole ? 0 : $this->booking(
                $booking,
                $service,
                (int) $employee['id'],
                $ids['location'][$booking->location] ?? ((int) $employee['default_location_id'] ?: null),
                $customers[$ids['customer'][$booking->customer] ?? 0] ?? null,
            ));
        }

        return true;
    }

    /**
     * @param array<string, mixed>      $service
     * @param array<string, mixed>|null $customer
     */
    private function booking(SourceBooking $booking, array $service, int $employeeId, ?int $locationId, ?array $customer): int
    {
        $now      = $this->utc($this->now);
        $isPast   = $booking->end <= $now;
        $isReturned = bccomp($booking->paid, '0', 2) > 0 && bccomp($booking->refunded, $booking->paid, 2) >= 0;
        $status   = match (true) {
            $isPast && $isReturned && in_array($booking->status, ['confirmed', 'completed'], true) => 'refunded',
            $isPast && $booking->status === 'confirmed'  => 'completed',
            // Nobody answered the request, and its time is over.
            $isPast && $booking->status === 'pending'    => 'cancelled',
            !$isPast && $booking->status === 'completed' => 'confirmed',
            default                                      => $booking->status,
        };
        $total   = bccomp($booking->paid, $booking->total, 2) > 0 ? $booking->paid : $booking->total;
        $created = min($booking->created ?? $booking->start, $now);
        if ($customer !== null && $customer['created_at'] > $created) {
            // Not every plugin knows since when; the first booking does.
            $this->store->update('minpin_customers', ['created_at' => $created], ['id' => (int) $customer['id']]);
        }
        $isPaid  = bccomp($booking->paid, '0', 2) > 0;
        $isFull  = $isPaid && bccomp($booking->paid, $total, 2) >= 0;

        $bookingId = $this->store->insert('minpin_bookings', [
            'uid'                => wp_generate_uuid4(),
            'customer_id'        => $customer !== null ? (int) $customer['id'] : null,
            'status'             => $status,
            'currency'           => $this->currency,
            'customer_name'      => $customer !== null ? self::cut(trim("{$customer['first_name']} {$customer['last_name']}"), 200) : '',
            'customer_email'     => (string) ($customer['email'] ?? ''),
            'customer_phone'     => (string) ($customer['phone'] ?? ''),
            'customer_notes'     => self::text($booking->customerNotes),
            'internal_notes'     => self::text($booking->staffNotes),
            'origin'             => 'unknown',
            'first_visit_gmt'    => $booking->start,
            'subtotal'           => $total,
            'total'              => $total,
            'date_created_gmt'   => $created,
            'date_modified_gmt'  => $created,
            'date_paid_gmt'      => $isFull ? $created : null,
            'date_cancelled_gmt' => $status === 'cancelled' ? min($booking->start, $now) : null,
            'created_at'         => $created,
        ]);

        $starts = new \DateTimeImmutable($booking->start, new \DateTimeZone('UTC'));
        $ends   = new \DateTimeImmutable($booking->end, new \DateTimeZone('UTC'));
        $times  = [];
        foreach ([
            'start'        => $starts,
            'end'          => $ends,
            'buffer_start' => $starts->modify('-' . (int) $service['buffer_time_before'] . ' minutes'),
            'buffer_end'   => $ends->modify('+' . (int) $service['buffer_time_after'] . ' minutes'),
        ] as $key => $at) {
            $times["{$key}_utc"]   = $this->utc($at);
            $times["{$key}_local"] = $at->setTimezone($this->now->getTimezone())->format('Y-m-d H:i:s');
        }
        $this->store->insert('minpin_reservations', $times + [
            'uid'         => wp_generate_uuid4(),
            'booking_id'  => $bookingId,
            'service_id'  => (int) $service['id'],
            'employee_id' => $employeeId,
            'location_id' => $locationId,
            'timezone'    => $this->now->getTimezone()->getName(),
            'start_gmt'   => $times['start_utc'],
            'end_gmt'     => $times['end_utc'],
            'capacity'    => $booking->people,
            'price'       => $total,
            'total_price' => $total,
        ]);

        if ($isPaid) {
            $paymentId = $this->store->insert('minpin_payments', [
                'module_type'        => 'appointment',
                'module_booking_id'  => $bookingId,
                'gateway'            => self::GATEWAY,
                'amount'             => $booking->paid,
                'currency'           => $this->currency,
                'status'             => 'completed',
                'payment_type'       => $isFull ? 'full' : 'deposit',
                'employee_id'        => $employeeId,
                'customer_id'        => $customer !== null ? (int) $customer['id'] : null,
                'description'        => self::cut($booking->paidWith, 100),
                'paid_at'            => $created,
                'date_created_gmt'   => $created,
                'date_processed_gmt' => $created,
                'created_at'         => $created,
            ]);
            if (bccomp($booking->refunded, '0', 2) > 0) {
                $this->store->insert('minpin_refunds', [
                    'payment_id'         => $paymentId,
                    'booking_id'         => $bookingId,
                    'amount'             => $booking->refunded,
                    'currency'           => $this->currency,
                    'status'             => 'completed',
                    'date_created_gmt'   => $created,
                    'date_completed_gmt' => $created,
                ]);
            }
        }

        return $bookingId;
    }

    /**
     * @param list<int> $ids
     * @return array<int, array<string, mixed>>
     */
    private function rows(string $table, array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));
        if ($ids === []) {
            return [];
        }
        $marks = implode(', ', array_fill(0, count($ids), '%d'));

        return array_column($this->store->rawQueryOrFail("SELECT * FROM {$this->store->tableName($table)} WHERE id IN ({$marks})", $ids), null, 'id');
    }

    private function utc(\DateTimeImmutable $at): string
    {
        return $at->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    /** What differs from the service; null when nothing does. */
    private static function own(?int $value, int $common): ?int
    {
        return $value === $common ? null : $value;
    }

    private static function status(bool $isActive): string
    {
        return $isActive ? 'published' : 'draft';
    }

    private static function text(string $text): string
    {
        return trim(wp_strip_all_tags($text));
    }

    private static function cut(string $text, int $length): string
    {
        return mb_substr(sanitize_text_field($text), 0, $length);
    }
}
