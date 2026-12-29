<?php

declare(strict_types=1);

namespace MinPin\Core\Exceptions;

class CurrencyMismatchException extends DomainException
{
    public static function forCurrencies(string $a, string $b): self
    {
        return new self(sprintf('Currency mismatch: cannot operate on %s and %s.', $a, $b));
    }
}
