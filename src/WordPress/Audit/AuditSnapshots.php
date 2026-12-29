<?php

declare(strict_types=1);

namespace MinPin\WordPress\Audit;

use MinPin\Core\Contracts\DataStoreInterface;

/** Records as they are in the database now: two readings around a request show what it changed. */
final class AuditSnapshots
{
    private const TABLES = [
        'booking'          => 'minpin_bookings',
        'customer'         => 'minpin_customers',
        'service'          => 'minpin_services',
        'service_category' => 'minpin_service_categories',
        'employee'         => 'minpin_employees',
        'location'         => 'minpin_locations',
        'coupon'           => 'minpin_coupons',
        'form_preset'      => 'minpin_form_presets',
        'payment'          => 'minpin_payments',
        'refund'           => 'minpin_refunds',
    ];

    /** What the record is called in the log. A customer is only a number: the name would outlive an erasure. */
    private const LABELS = [
        'service'          => 'title',
        'service_category' => 'name',
        'employee'         => 'name',
        'location'         => 'name',
        'coupon'           => 'code',
        'form_preset'      => 'title',
    ];

    /** Kept by the plugin itself, not changed by a person. */
    private const BOOKKEEPING = [
        'id', 'uid', 'created_at', 'updated_at', 'date_created_gmt', 'date_modified_gmt', 'date_completed_gmt',
        'date_processed_gmt', 'date_cancelled_gmt', 'payment_due_gmt', 'paid_at', 'refunded_at', 'active_code', 'usage_count', 'identity_hash', 'phone_e164', 'match_provenance',
    ];

    /** entity type => [its column in minpin_service_employees, the other side, the field's name] */
    private const RELATIONS = [
        'service'  => ['service_id', 'employee_id', 'employees'],
        'employee' => ['employee_id', 'service_id', 'services'],
    ];

    private const DAYS = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'];

    public function __construct(private readonly DataStoreInterface $store)
    {
    }

    /**
     * @param list<int> $ids
     * @return array<int, array{fields: array<string, mixed>, details: array<string, mixed>}> without the ids that do not exist
     */
    public function of(string $entityType, array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }
        if ($entityType === 'schedule') {
            return $this->schedules($ids);
        }
        if (!isset(self::TABLES[$entityType])) {
            return [];
        }

        $out = [];
        foreach ($this->store->query(self::TABLES[$entityType], ['id__in' => $ids]) as $row) {
            $out[(int) $row['id']] = [
                'fields'  => array_diff_key($row, array_flip(self::BOOKKEEPING)),
                'details' => $this->detailsOf($entityType, $row),
            ];
        }

        return $this->withRelations($entityType, $out);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function detailsOf(string $entityType, array $row): array
    {
        $details = isset(self::LABELS[$entityType]) ? ['label' => (string) $row[self::LABELS[$entityType]]] : [];
        if ($entityType === 'payment') {
            $details['booking_id'] = (int) $row['module_booking_id'];
        }
        if ($entityType === 'refund') {
            $details += ['booking_id' => (int) $row['booking_id'], 'payment_id' => (int) $row['payment_id']];
        }

        return $details;
    }

    /**
     * @param array<int, array{fields: array<string, mixed>, details: array<string, mixed>}> $records
     * @return array<int, array{fields: array<string, mixed>, details: array<string, mixed>}>
     */
    private function withRelations(string $entityType, array $records): array
    {
        if (!isset(self::RELATIONS[$entityType]) || $records === []) {
            return $records;
        }
        [$own, $other, $field] = self::RELATIONS[$entityType];
        foreach ($records as &$record) {
            $record['fields'][$field] = [];
        }
        unset($record);
        foreach ($this->store->query('minpin_service_employees', [$own . '__in' => array_keys($records), 'orderby' => $other . ' ASC']) as $row) {
            $id = (int) $row[$own];
            unset($row['id'], $row[$own]);
            if (isset($records[$id])) {
                $records[$id]['fields'][$field][] = $row;
            }
        }

        return $records;
    }

    /**
     * A schedule as eight fields: the days of the week, and the dates that differ from it.
     *
     * @param list<int> $employeeIds
     * @return array<int, array{fields: array<string, mixed>, details: array<string, mixed>}>
     */
    private function schedules(array $employeeIds): array
    {
        $out = [];
        foreach ($this->store->query('minpin_employees', ['id__in' => $employeeIds]) as $employee) {
            $out[(int) $employee['id']] = [
                'fields'  => array_fill_keys([...self::DAYS, 'exceptions'], []),
                'details' => ['label' => (string) $employee['name']],
            ];
        }
        foreach ($this->store->query('minpin_schedules', ['employee_id__in' => $employeeIds, 'orderby' => 'start_time ASC, id ASC']) as $row) {
            $id   = (int) $row['employee_id'];
            $what = [$row['type'], $row['start_time'], $row['end_time'], $row['location_id']];
            if (!isset($out[$id])) {
                continue;
            }
            if (isset($row['day_of_week'])) {
                $out[$id]['fields'][self::DAYS[$row['day_of_week']]][] = $what;
            } else {
                $out[$id]['fields']['exceptions'][] = [$row['start_date'], $row['end_date'], ...$what];
            }
        }

        return $out;
    }
}
