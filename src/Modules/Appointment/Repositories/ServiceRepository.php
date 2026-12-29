<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Repositories;

use MinPin\Core\Contracts\DataStoreInterface;
use MinPin\Core\Contracts\EntityInterface;
use MinPin\Core\Contracts\EventDispatcherInterface;
use MinPin\Core\Contracts\RepositoryInterface;
use MinPin\Modules\Appointment\Entities\Service;
use MinPin\WordPress\Repository\CollectionCriteria;

class ServiceRepository implements RepositoryInterface
{
    private string $table = 'minpin_services';

    /** @var array<int, Service> */
    private array $identityMap = [];

    public function __construct(
        private readonly DataStoreInterface $dataStore,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly ServiceEmployeeRepository $serviceEmployeeRepo,
        private readonly string $currency = 'USD',
    ) {
    }

    public function findById(int $id): ?EntityInterface
    {
        if (isset($this->identityMap[$id])) {
            return $this->identityMap[$id];
        }

        $row = $this->dataStore->get($this->table, $id);
        if ($row === null) {
            return null;
        }

        return $this->hydrate($row);
    }

    /**
     * Batch-fetch services by a list of IDs.
     *
     * Returns a map of serviceId => Service for IDs that exist in the DB.
     * Missing IDs are silently omitted. Used by BookingWritePipeline to
     * assemble the $services map required by PriceCalculator::applyDiscounts().
     *
     * @param int[] $ids
     * @return array<int, Service>
     */
    public function findByIds(array $ids): array
    {
        if (empty($ids)) {
            return [];
        }

        $uniqueIds = array_values(array_unique(array_map('intval', $ids)));

        // Check identity map first — collect only uncached IDs.
        $result    = [];
        $fetchIds  = [];
        foreach ($uniqueIds as $id) {
            if (isset($this->identityMap[$id])) {
                $result[$id] = $this->identityMap[$id];
            } else {
                $fetchIds[] = $id;
            }
        }

        if (!empty($fetchIds)) {
            // Single batch query — not N individual get() calls.
            $rows = $this->dataStore->query($this->table, ['id__in' => $fetchIds]);
            foreach ($rows as $row) {
                $service = $this->hydrate($row); // hydrate() also populates identityMap
                $result[$service->getId()] = $service;
            }
        }

        return $result;
    }

    public function findAll(array $criteria = []): array
    {
        $search = null;
        if (isset($criteria['search'])) {
            $search = $criteria['search'];
            unset($criteria['search']);
        }

        $criteria = $this->resolveFilters($criteria);
        $criteria = CollectionCriteria::normalize($criteria);

        if ($search !== null && $search !== '') {
            return $this->findAllWithSearch($search, $criteria);
        }

        $rows = $this->dataStore->query($this->table, $criteria);
        return array_map(fn (array $row): Service => $this->hydrate($row), $rows);
    }

    private const ALLOWED_ORDER_COLUMNS = ['title', 'price', 'duration', 'sort_order', 'is_active', 'created_at'];

    /** @return Service[] */
    private function findAllWithSearch(string $search, array $criteria): array
    {
        $fullTable = $this->dataStore->tableName($this->table);
        [$where, $args] = $this->searchWhere($search, $criteria);
        $sql = "SELECT * FROM `{$fullTable}` WHERE {$where}";

        $sql .= ' ORDER BY ' . $this->sanitizeOrderBy($criteria['orderby'] ?? 'sort_order ASC');

        if (isset($criteria['limit'])) {
            $sql .= ' LIMIT %d';
            $args[] = (int) $criteria['limit'];
            if (isset($criteria['offset'])) {
                $sql .= ' OFFSET %d';
                $args[] = (int) $criteria['offset'];
            }
        }

        $rows = $this->dataStore->rawQuery($sql, $args);
        return array_map(fn (array $row): Service => $this->hydrate($row), $rows);
    }

    /** Columns a search may be combined with; anything else in the criteria is ignored. */
    private const SEARCH_FILTERS = [
        'is_active' => 'is_active',
        'status' => 'status',
        'type' => 'type',
        'category_id' => 'category_id',
        'default_location_id' => 'default_location_id',
        'id__in' => 'id',
    ];

    /**
     * @param array<string, mixed> $criteria
     * @return array{string, list<mixed>}
     */
    private function searchWhere(string $search, array $criteria): array
    {
        $where = ['title LIKE %s'];
        $args = ['%' . $search . '%'];

        foreach (array_intersect_key($criteria, self::SEARCH_FILTERS) as $key => $value) {
            $column = self::SEARCH_FILTERS[$key];
            if ($value === []) {
                continue;
            }
            if ($value === null) {
                $where[] = "{$column} IS NULL";
            } elseif (is_array($value)) {
                $where[] = "{$column} IN (" . implode(', ', array_fill(0, count($value), '%s')) . ')';
                array_push($args, ...array_values($value));
            } else {
                $where[] = "{$column} = %s";
                $args[] = $value;
            }
        }

        return [implode(' AND ', $where), $args];
    }

    private function sanitizeOrderBy(string $orderby): string
    {
        $parts = explode(' ', trim(explode(',', $orderby)[0]), 2);
        $column = $parts[0] ?? 'sort_order';
        $direction = strtoupper($parts[1] ?? 'ASC');

        if (!in_array($column, self::ALLOWED_ORDER_COLUMNS, true)) {
            $column = 'sort_order';
        }
        if (!in_array($direction, ['ASC', 'DESC'], true)) {
            $direction = 'ASC';
        }

        return "{$column} {$direction}, id ASC";
    }

    public function count(array $criteria = []): int
    {
        $search = $criteria['search'] ?? null;
        unset($criteria['search']);

        $criteria = $this->resolveFilters($criteria);
        $criteria = CollectionCriteria::normalize($criteria);
        unset($criteria['limit'], $criteria['offset'], $criteria['orderby']);

        if ($search !== null && $search !== '') {
            return $this->countWithSearch((string) $search, $criteria);
        }

        return $this->dataStore->count($this->table, $criteria);
    }

    private function countWithSearch(string $search, array $criteria): int
    {
        $fullTable = $this->dataStore->tableName($this->table);
        [$where, $args] = $this->searchWhere($search, $criteria);
        $sql = "SELECT COUNT(*) AS c FROM `{$fullTable}` WHERE {$where}";

        $rows = $this->dataStore->rawQuery($sql, $args);
        return isset($rows[0]['c']) ? (int) $rows[0]['c'] : 0;
    }

    public function save(EntityInterface $entity): void
    {
        /** @var Service $entity */
        if ($entity->isNew()) {
            $data = $entity->toArray();
            unset($data['id'], $data['created_at'], $data['updated_at']);

            $id = $this->dataStore->insert($this->table, $data);
            $entity->setId($id);

            $event = new \stdClass();
            $event->service = $entity;
            $this->eventDispatcher->dispatch('service.created', $event);
        } elseif ($entity->hasChanges()) {
            $this->dataStore->update(
                $this->table,
                $entity->getChangedValues(),
                ['id' => $entity->getId()],
            );

            $event = new \stdClass();
            $event->service = $entity;
            $this->eventDispatcher->dispatch('service.updated', $event);
        }

        $entity->markClean();
        if ($entity->getId() !== null) {
            $this->identityMap[$entity->getId()] = $entity;
        }
    }

    public function delete(EntityInterface $entity): void
    {
        /** @var Service $entity */
        $this->dataStore->delete($this->table, ['id' => $entity->getId()]);

        $event = new \stdClass();
        $event->service = $entity;
        $this->eventDispatcher->dispatch('service.deleted', $event);

        if ($entity->getId() !== null) {
            unset($this->identityMap[$entity->getId()]);
        }
    }

    /**
     * If `employee_id` is in criteria, resolve it to an id__in filter via the
     * service_employees join table. If no services exist for that employee the
     * result set will be empty (id__in with an empty list).
     *
     * Also maps `location_id` to `default_location_id` equality for simple
     * scalar filtering (no M2M table for locations in 5b-3a), and `category_id` 0 to NULL.
     *
     * @param array<string, mixed> $criteria
     * @return array<string, mixed>
     */
    private function resolveFilters(array $criteria): array
    {
        if (isset($criteria['employee_id'])) {
            $employeeId = (int) $criteria['employee_id'];
            unset($criteria['employee_id']);
            $serviceIds = $this->serviceEmployeeRepo->findServiceIdsForEmployee($employeeId);
            $criteria['id__in'] = empty($serviceIds) ? [0] : $serviceIds;
        }

        if (isset($criteria['location_id'])) {
            $criteria['default_location_id'] = (int) $criteria['location_id'];
            unset($criteria['location_id']);
        }

        // 0 asks for the services without a category.
        if (isset($criteria['category_id'])) {
            $criteria['category_id'] = (int) $criteria['category_id'] ?: null;
        }

        return $criteria;
    }

    private function hydrate(array $row): Service
    {
        $entity = Service::fromRow($row, $this->currency);
        if ($entity->getId() !== null) {
            $variations = $this->serviceEmployeeRepo->findByService($entity->getId());
            $entity->setVariations($variations);
            $this->identityMap[$entity->getId()] = $entity;
        }
        return $entity;
    }
}
