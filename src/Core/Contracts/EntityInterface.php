<?php
declare(strict_types=1);
namespace MinPin\Core\Contracts;

interface EntityInterface
{
    public function getId(): ?int;
    public function isNew(): bool;
    public function toArray(): array;
    public function getChanges(): array;
    public function hasChanges(): bool;
    public function markClean(): void;
}
