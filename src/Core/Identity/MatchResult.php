<?php

declare(strict_types=1);

namespace MinPin\Core\Identity;

/**
 * Outcome of CustomerMatchService::match().
 *
 * `kind` is one of the REUSE / CREATE_NEW / CREATE_CONFLICT constants. `method`
 * records the matching branch (email_strict, phone_strict, phone_strict_email_unknown,
 * email_unknown, walk_in, conflict) — becomes match_provenance.method on the customer row.
 */
final class MatchResult
{
    public const REUSE = 'reuse';
    public const CREATE_NEW = 'create_new';
    public const CREATE_CONFLICT = 'create_conflict';

    public function __construct(
        public readonly string $kind,
        public readonly string $method,
        public readonly ?string $normalizedEmail = null,
        public readonly ?string $normalizedPhone = null,
        public readonly ?int $customerId = null,
        public readonly ?int $emailMatchedId = null,
        public readonly ?int $phoneMatchedId = null,
    ) {
    }
}
