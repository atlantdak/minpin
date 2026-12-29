<?php

declare(strict_types=1);

namespace MinPin\Core\Security;

final class RateLimitDecision
{
    public function __construct(
        public readonly bool $allowed,
        public readonly int $count,
        public readonly int $retryAfter,
        public readonly ?string $errorCode = null,
    ) {
    }
}
