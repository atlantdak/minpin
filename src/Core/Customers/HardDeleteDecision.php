<?php

declare(strict_types=1);

namespace MinPin\Core\Customers;

final class HardDeleteDecision
{
    public function __construct(
        public readonly bool $allowed,
        public readonly ?string $errorCode = null,
        public readonly ?string $errorMessage = null,
        public readonly int $status = 200,
    ) {
    }

    public static function allow(): self
    {
        return new self(true);
    }

    public static function deny(string $code, string $message, int $status): self
    {
        return new self(false, $code, $message, $status);
    }
}
