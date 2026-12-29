<?php

declare(strict_types=1);

namespace MinPin\Core\DateTime;

final class DstError
{
    /**
     * @param string   $code         minpin_dst_nonexistent | minpin_dst_ambiguous
     * @param string[] $occurrences  For ambiguous: both UTC ISO-8601 candidates. Empty for nonexistent.
     */
    public function __construct(
        public readonly string $code,
        public readonly array $occurrences = [],
    ) {
    }
}
