<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Bookings;

use MinPin\Core\ActivityLog\ActivityLogger;
use MinPin\Core\ActivityLog\ActivityNote;
use MinPin\Core\ActivityLog\AuditFields;
use MinPin\Core\Contracts\DataStoreInterface;

/** The "History" card of a booking: what happened to it, and what staff wrote there. */
final class BookingHistory
{
    private const LIMIT = 200;

    public function __construct(
        private readonly DataStoreInterface $store,
        private readonly ActivityLogger $logger,
    ) {
    }

    /** @return list<array{id: int, action: string, description: string, user_name: string, created_at: string}> newest first */
    public function of(int $bookingId, bool $withMoney): array
    {
        $rows = $this->store->query('minpin_activity_log', [
            'entity_type'         => 'booking',
            'entity_id'           => $bookingId,
            // Edits recorded for the site administrator are in the audit log.
            'module_type__not_in' => [AuditFields::MODULE],
            'orderby'             => 'id desc',
            'limit'               => self::LIMIT,
        ]);

        $entries = [];
        foreach ($rows as $row) {
            $note = json_decode((string) ($row['new_values'] ?? ''), true)['note'] ?? [];
            if (!$withMoney && array_intersect(['amount', 'paid'], array_keys($note['params'] ?? [])) !== []) {
                continue;
            }
            $status = json_decode((string) ($row['diff'] ?? ''), true)['status']['to'] ?? null;
            $plain  = in_array($note['code'] ?? '', ['booking_created', 'booking_updated'], true);

            $entries[] = [
                'id'          => (int) $row['id'],
                'action'      => $row['action'] === 'updated' && is_string($status) ? $status : (string) $row['action'],
                'description' => $plain ? '' : html_entity_decode(ActivityNote::textOf($row), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'user_name'   => $row['actor_type'] === 'customer' ? __('Customer', 'minpin') : (string) $row['user_name'],
                'created_at'  => (string) $row['created_at'],
            ];
        }

        return $entries;
    }

    public function add(int $bookingId, string $text): void
    {
        $this->logger->log(
            entityType: 'booking',
            entityId: $bookingId,
            action: ActivityLogger::STAFF_NOTE,
            description: $text,
            moduleType: 'appointment',
            actorType: 'user',
        );
    }
}
