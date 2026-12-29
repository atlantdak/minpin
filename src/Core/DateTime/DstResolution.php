<?php

declare(strict_types=1);

namespace MinPin\Core\DateTime;

use DateTimeImmutable;

final class DstResolution
{
    public function __construct(
        public readonly DateTimeImmutable $utc,
    ) {
    }
}
