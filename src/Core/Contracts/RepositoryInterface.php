<?php
declare(strict_types=1);
namespace MinPin\Core\Contracts;

interface RepositoryInterface
{
    public function findById(int $id): ?EntityInterface;
    public function findAll(array $criteria = []): array;
    public function count(array $criteria = []): int;
    public function save(EntityInterface $entity): void;
    public function delete(EntityInterface $entity): void;
}
