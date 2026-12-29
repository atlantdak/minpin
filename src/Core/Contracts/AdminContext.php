<?php
// src/Core/Contracts/AdminContext.php
declare(strict_types=1);

namespace MinPin\Core\Contracts;

final class AdminContext
{
    public function __construct(
        public readonly int $userId,
        public readonly string $locale,
        public readonly string $timezone,
    ) {}
}
