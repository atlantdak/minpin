<?php

declare(strict_types=1);

namespace MinPin\Core\Exceptions;

class InvalidTransitionException extends DomainException
{
    public static function forStatus(string $from, string $to): self
    {
        return new self(sprintf('Cannot transition from "%s" to "%s".', $from, $to));
    }
}
