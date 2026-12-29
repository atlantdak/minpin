<?php

declare(strict_types=1);

namespace MinPin\WordPress\Audit;

use MinPin\Core\ActivityLog\ActivityNote;
use MinPin\Core\ActivityLog\AuditDiff;
use MinPin\Core\ActivityLog\AuditFields;

/**
 * A stored row as the Audit log screen gets it. Rows are cleaned on the way out as well: older ones
 * were written with private values, and texts from other parts of the plugin may name an address.
 */
final class AuditLogPresenter
{
    private const EMAIL = '/[^\s<>"\'“”()]+@[^\s<>"\'“”()]+\.[^\s<>"\'“”(),;]+/u';

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function item(array $row): array
    {
        $type    = (string) $row['entity_type'];
        $isAudit = $row['module_type'] === AuditFields::MODULE;
        $new     = self::json($row['new_values'] ?? null);
        $isUser  = $row['actor_type'] === 'user';

        return [
            'id'             => (int) $row['id'],
            'created_at_gmt' => str_replace(' ', 'T', (string) $row['created_at']) . 'Z',
            'actor'          => [
                'type' => (string) $row['actor_type'],
                'id'   => $isUser && $row['user_id'] !== null ? (int) $row['user_id'] : null,
                'name' => $isUser ? (string) $row['user_name'] : '',
            ],
            'entity'         => [
                'type'       => $type,
                'id'         => (int) $row['entity_id'],
                'label'      => $isAudit ? self::text($new['label'] ?? null) : null,
                'booking_id' => $isAudit && !empty($new['booking_id']) ? (int) $new['booking_id'] : null,
            ],
            'action'         => (string) $row['action'],
            'attempt'        => $isAudit ? self::text($new['attempt'] ?? null) : null,
            'changes'        => self::changes($type, $row, $isAudit ? [] : $new),
            'description'    => $isAudit ? null : self::text(ActivityNote::textOf($row)),
            // A customer's address is personal data the owner does not need here.
            'ip'             => $isUser && $row['ip_address'] !== '' ? (string) $row['ip_address'] : null,
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, mixed> $new
     * @return list<array<string, mixed>>
     */
    private static function changes(string $type, array $row, array $new): array
    {
        $diff = self::json($row['diff'] ?? null);
        if (is_array($diff['before'] ?? null)) {
            $diff = array_fill_keys(array_keys($diff['before']), []); // erasures before the audit log
        }
        $diff = array_filter($diff, 'is_array');
        if ($diff === []) {
            $diff = AuditDiff::diff(
                AuditFields::openValues($type, self::json($row['old_values'] ?? null)),
                AuditFields::openValues($type, $new),
            );
        }

        $out = [];
        foreach (AuditFields::withoutPrivateValues($type, $diff) as $field => $change) {
            $out[] = ['field' => (string) $field] + $change;
        }

        return $out;
    }

    private static function text(mixed $value): ?string
    {
        $text = is_scalar($value) ? trim(html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8')) : '';

        return $text === '' ? null : (string) preg_replace(self::EMAIL, '…', $text);
    }

    /** @return array<string, mixed> */
    private static function json(mixed $value): array
    {
        $decoded = is_string($value) ? json_decode($value, true) : null;

        return is_array($decoded) ? $decoded : [];
    }
}
