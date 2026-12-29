<?php

declare(strict_types=1);

namespace MinPin\Core\DateTime;

final class TimezoneDecision
{
    public function __construct(
        public readonly string $timezone,
        public readonly string $source, // override|location|service|employee|site
    ) {
    }
}
