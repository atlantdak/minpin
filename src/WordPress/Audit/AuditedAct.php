<?php

declare(strict_types=1);

namespace MinPin\WordPress\Audit;

/** One thing a request is about to do, as the audit log names it. */
final class AuditedAct
{
    public const CREATE = 'create';
    public const UPDATE = 'update';
    public const DELETE = 'delete';
    /** Leaves no trace in the row itself: recorded whenever the request succeeds. */
    public const NOTE = 'note';
    /** Recorded by the service that does it; here only a refusal is. */
    public const ELSEWHERE = 'elsewhere';

    /**
     * @param int         $id        0 when the id is known only from the answer, or the act has no single record
     * @param string|null $action    the name in the log; null: created, updated, trashed or deleted by what happened
     * @param string|null $batchPart 'create' | 'update' | 'delete': where in a batch answer this act is
     * @param array<string, mixed> $details
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $entityType,
        public readonly int $id = 0,
        public readonly ?string $action = null,
        /** A refusal (403) of this act is worth a row: it is about access, money or personal data. */
        public readonly bool $sensitive = false,
        public readonly ?string $batchPart = null,
        public readonly int $batchIndex = 0,
        public readonly array $details = [],
    ) {
    }
}
