<?php

declare(strict_types=1);

namespace MinPin\Core\Security;

final class HmacVerifyResult
{
    public const VALID = 'valid';
    public const INVALID = 'invalid';
    public const EXPIRED = 'expired';
    public const USED = 'used';

    public function __construct(
        public readonly string $kind,
        public readonly array $claims = [],
    ) {
    }
}
