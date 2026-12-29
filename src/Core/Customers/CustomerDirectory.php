<?php

declare(strict_types=1);

namespace MinPin\Core\Customers;

use MinPin\Core\Contracts\DataStoreInterface;
use DateTimeImmutable;

/**
 * Read-side extension over CustomerRepository for the REST controller.
 * Uses the WpDataStore suffix-operator API (__in, __like, __gte/__lte, __or).
 */
class CustomerDirectory
{
    private const TABLE = 'minpin_customers';

    public function __construct(
        private readonly CustomerRepository $inner,
        private readonly DataStoreInterface $store,
    ) {
    }

    public function findById(int $id): ?Customer
    {
        return $this->inner->findById($id);
    }

    /**
     * @param array<string, mixed> $filters
     * @return list<array<string, mixed>>
     */
    public function findMany(array $filters): array
    {
        return $this->store->query(self::TABLE, $this->buildCriteria($filters));
    }

    /** @param array<string, mixed> $filters */
    public function count(array $filters): int
    {
        $criteria = $this->buildCriteria($filters);
        unset($criteria['limit'], $criteria['offset'], $criteria['orderby']);
        return $this->store->count(self::TABLE, $criteria);
    }

    /**
     * @param array<string, mixed> $pagination
     * @return list<array<string, mixed>>
     */
    public function search(string $term, array $pagination): array
    {
        return $this->store->query(self::TABLE, $this->searchCriteria($term, $pagination));
    }

    /** @param array<string, mixed> $filters */
    public function countSearch(string $term, array $filters): int
    {
        $criteria = $this->searchCriteria($term, $filters);
        unset($criteria['limit'], $criteria['offset'], $criteria['orderby']);
        return $this->store->count(self::TABLE, $criteria);
    }

    /**
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    private function searchCriteria(string $term, array $filters): array
    {
        $criteria = $this->buildCriteria($filters);
        $criteria['__or'] = [
            ['first_name__like' => '%' . $term . '%'],
            ['last_name__like'  => '%' . $term . '%'],
            ['email__like'      => '%' . $term . '%'],
            ['phone__like'      => '%' . $term . '%'],
            ['phone_e164__like' => '%' . $term . '%'],
        ];
        return $criteria;
    }

    /**
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    private function buildCriteria(array $filters): array
    {
        $criteria = [];
        foreach (['potential_duplicate_of', 'is_erased'] as $col) {
            if (array_key_exists($col, $filters) && $filters[$col] !== null) {
                $criteria[$col] = $filters[$col];
            }
        }
        if (($filters['after'] ?? null) instanceof DateTimeImmutable) {
            $criteria['created_at__gte'] = $filters['after']->format('Y-m-d H:i:s');
        }
        if (($filters['before'] ?? null) instanceof DateTimeImmutable) {
            $criteria['created_at__lte'] = $filters['before']->format('Y-m-d H:i:s');
        }

        $page    = max(1, (int) ($filters['page'] ?? 1));
        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 10)));

        $orderbyCol = is_string($filters['orderby'] ?? null) ? $filters['orderby'] : 'id';
        $order      = (($filters['order'] ?? 'desc') === 'asc') ? 'asc' : 'desc';
        $criteria['orderby'] = $orderbyCol . ' ' . $order;
        $criteria['limit']   = $perPage;
        $criteria['offset']  = ($page - 1) * $perPage;

        return $criteria;
    }
}
