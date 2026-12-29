<?php

declare(strict_types=1);

namespace MinPin\Core\Security;

/**
 * Result of IdempotencyStore::claim() — semantically richer than IdempotencyLookup
 * because it distinguishes between ACQUIRED (caller proceeds) vs HIT (return cached)
 * vs IN_PROGRESS (409).
 *
 * @see /wp-content/plugins/minpin/src/Core/Security/IdempotencyStore.php::claim
 */
final class IdempotencyClaim
{
    public const ACQUIRED    = 'acquired';     // INSERT IGNORE won; caller proceeds, must call finalize() post-commit.
    public const HIT         = 'hit';          // Row exists, hash matches, status > 0 — return cachedStatus + cachedBody.
    public const IN_PROGRESS = 'in_progress';  // Row exists, hash matches, status == 0 — concurrent caller holds the claim.
    public const CONFLICT    = 'conflict';     // Row exists, hash mismatches.

    public function __construct(
        public readonly string $kind,
        public readonly ?int $cachedStatus = null,
        public readonly ?string $cachedBody = null,
        /** ACQUIRED only: identifies this hold of the key, for extend() and release(). */
        public readonly ?int $lease = null,
    ) {
    }
}
