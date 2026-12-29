<?php

declare(strict_types=1);

namespace MinPin\Core\Exceptions;

/**
 * Thrown when a DB INSERT fails with a unique-key constraint violation (MySQL 1062).
 *
 * Callers that need idempotent inserts can catch this exception and treat it as a no-op.
 * The exception is intentionally NOT a RuntimeException subtype so callers can distinguish
 * it from unexpected DB errors.
 */
class DuplicateKeyException extends \RuntimeException
{
    public function __construct(string $table, string $message = '')
    {
        parent::__construct(
            $message !== ''
                ? $message
                : sprintf('Duplicate key violation on table: %s', $table),
        );
    }
}
