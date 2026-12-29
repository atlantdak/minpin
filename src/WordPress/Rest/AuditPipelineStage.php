<?php

declare(strict_types=1);

namespace MinPin\WordPress\Rest;

use MinPin\Core\ActivityLog\ActivityLogger;
use MinPin\Core\ActivityLog\AuditDiff;
use MinPin\Core\ActivityLog\AuditFields;

/** Writes one row of the audit log: who, what, and which fields changed, without private values. */
class AuditPipelineStage
{
    public function __construct(private readonly ActivityLogger $logger)
    {
    }

    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     * @param array<string, mixed> $details `label` (the record's name) and ids of related records
     */
    public function record(
        string $entityType,
        int $entityId,
        string $action,
        string $actorType = 'user',
        array $before = [],
        array $after = [],
        array $details = [],
    ): void {
        $this->logger->log(
            entityType: $entityType,
            entityId: $entityId,
            action: $action,
            description: trim(sprintf('%s %s %s', $entityType, $entityId > 0 ? '#' . $entityId : '', $action)),
            newValues: $details === [] ? null : $details,
            moduleType: AuditFields::MODULE,
            actorType: $actorType,
            diff: AuditFields::withoutPrivateValues($entityType, AuditDiff::diff($before, $after)),
            userAgent: sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'] ?? '')),
        );
    }
}
