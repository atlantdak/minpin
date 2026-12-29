<?php

declare(strict_types=1);

namespace MinPin\Core\Entity;

use MinPin\Core\Contracts\EntityInterface;
use MinPin\Core\Traits\ChangeTracking;

abstract class AbstractEntity implements EntityInterface
{
    use ChangeTracking;

    protected ?int $id;

    public function __construct(?int $id = null)
    {
        $this->id = $id;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function isNew(): bool
    {
        return $this->id === null;
    }

    public function setId(int $id): void
    {
        if ($this->id !== null) {
            throw new \LogicException('Entity ID cannot be changed once set.');
        }
        $this->id = $id;
    }

    abstract public function toArray(): array;
}
