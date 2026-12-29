<?php

declare(strict_types=1);

namespace MinPin\Core\ActivityLog;

/**
 * What of a change may be kept in the audit log: the name of every changed field, and the value only
 * of the fields listed here. Contacts, notes, keys and secrets are never listed, so a column added
 * later reaches the log by its name alone.
 */
final class AuditFields
{
    /** module_type of the rows only the audit log shows; the other readers of the table skip them. */
    public const MODULE = 'audit';

    private const VALUES = [
        'booking'          => ['status'],
        'customer'         => ['wp_user_id'],
        'employee'         => ['status', 'wp_user_id'],
        'service'          => ['status', 'price', 'duration'],
        'service_category' => ['name'],
        'location'         => ['status'],
        'coupon'           => ['status', 'type', 'amount', 'expiration_date', 'usage_limit'],
        'payment'          => ['status', 'amount', 'currency', 'gateway'],
        'refund'           => ['status', 'amount', 'currency'],
        'user'             => ['role'],
    ];

    /**
     * @param array<string, array{from: mixed, to: mixed}> $diff AuditDiff::diff()
     * @return array<string, array{from?: mixed, to?: mixed}> a field without values is a name only
     */
    public static function withoutPrivateValues(string $entityType, array $diff): array
    {
        $open = self::VALUES[$entityType] ?? [];
        $out  = [];
        foreach ($diff as $field => $change) {
            $out[$field] = in_array($field, $open, true) && is_array($change)
                ? array_intersect_key($change, ['from' => 0, 'to' => 0])
                : [];
        }

        return $out;
    }

    /**
     * The fields a new record is described by.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function openValues(string $entityType, array $row): array
    {
        return array_filter(
            array_intersect_key($row, array_flip(self::VALUES[$entityType] ?? [])),
            static fn (mixed $value): bool => $value !== null && $value !== '',
        );
    }
}
