<?php

declare(strict_types=1);

namespace MinPin\Core\Database;

final class NamedLock
{
    /**
     * Whether this answer of GET_LOCK() means that the lock is ours: 1 from MySQL, and "1=1" from the
     * SQLite driver of WordPress (Playground), which has one writer at a time and no named locks.
     */
    public static function isTaken(mixed $answer): bool
    {
        return in_array(is_scalar($answer) ? (string) $answer : '', ['1', '1=1'], true);
    }
}
