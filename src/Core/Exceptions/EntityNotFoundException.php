<?php

declare(strict_types=1);

namespace MinPin\Core\Exceptions;

class EntityNotFoundException extends DomainException
{
    public static function forId(string $type, int $id): self
    {
        return new self(sprintf('%s with ID %d not found.', $type, $id));
    }
}
