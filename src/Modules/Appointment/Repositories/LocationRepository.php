<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Repositories;

use MinPin\Core\Contracts\DataStoreInterface;
use MinPin\Core\Contracts\EntityInterface;
use MinPin\Core\Contracts\EventDispatcherInterface;
use MinPin\Core\Contracts\RepositoryInterface;
use MinPin\Modules\Appointment\Entities\Location;
use MinPin\WordPress\Repository\CollectionCriteria;

class LocationRepository implements RepositoryInterface
{
    private string $table = 'minpin_locations';

    /** @var array<int, Location> */
    private array $identityMap = [];

    public function __construct(
        private readonly DataStoreInterface $dataStore,
        private readonly EventDispatcherInterface $eventDispatcher,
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
     * Batch-fetch locations by a list of IDs.
     *
     * Returns a map of locationId => Location for IDs that exist; missing IDs are
     * omitted. Single `id__in` query (no N+1) with identity-map reuse. Used by the
     * EntityLabelResolver to resolve reservation location names.
     *
     * @param int[] $ids
     * @return array<int, Location>
     */
    public function findByIds(array $ids): array
    {
        if (empty($ids)) {
            return [];
        }

        $uniqueIds = array_values(array_unique(array_map('intval', $ids)));

        $result   = [];
        $fetchIds = [];
        foreach ($uniqueIds as $id) {
            if (isset($this->identityMap[$id])) {
                $result[$id] = $this->identityMap[$id];
            } else {
                $fetchIds[] = $id;
            }
        }

        if (!empty($fetchIds)) {
            $rows = $this->dataStore->query($this->table, ['id__in' => $fetchIds]);
            foreach ($rows as $row) {
                $location = $this->hydrate($row);
                if ($location->getId() !== null) {
                    $result[$location->getId()] = $location;
                }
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

        $criteria = CollectionCriteria::normalize($criteria);

        if ($search !== null && $search !== '') {
            return $this->findAllWithSearch($search, $criteria);
        }

        $rows = $this->dataStore->query($this->table, $criteria);
        return array_map(fn (array $row): Location => $this->hydrate($row), $rows);
    }

    private const ALLOWED_ORDER_COLUMNS = ['name', 'sort_order', 'is_active', 'created_at'];

    /** @return Location[] */
    private function findAllWithSearch(string $search, array $criteria): array
    {
        $fullTable = $this->dataStore->tableName($this->table);
        $sql = "SELECT * FROM `{$fullTable}` WHERE name LIKE %s";
        $args = ['%' . $search . '%'];

        if (isset($criteria['is_active'])) {
            $sql .= ' AND is_active = %s';
            $args[] = $criteria['is_active'];
        }
        if (!empty($criteria['status'])) {
            $statuses = (array) $criteria['status'];
            $sql .= ' AND status IN (' . implode(', ', array_fill(0, count($statuses), '%s')) . ')';
            array_push($args, ...array_values($statuses));
        }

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
        return array_map(fn (array $row): Location => $this->hydrate($row), $rows);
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
        $sql = "SELECT COUNT(*) AS c FROM `{$fullTable}` WHERE name LIKE %s";
        $args = ['%' . $search . '%'];

        if (isset($criteria['is_active'])) {
            $sql .= ' AND is_active = %s';
            $args[] = $criteria['is_active'];
        }
        if (!empty($criteria['status'])) {
            $statuses = (array) $criteria['status'];
            $sql .= ' AND status IN (' . implode(', ', array_fill(0, count($statuses), '%s')) . ')';
            array_push($args, ...array_values($statuses));
        }

        $rows = $this->dataStore->rawQuery($sql, $args);
        return isset($rows[0]['c']) ? (int) $rows[0]['c'] : 0;
    }

    public function save(EntityInterface $entity): void
    {
        /** @var Location $entity */
        if ($entity->isNew()) {
            $data = $entity->toArray();
            unset($data['id'], $data['created_at'], $data['updated_at']);

            $id = $this->dataStore->insert($this->table, $data);
            $entity->setId($id);

            $event = new \stdClass();
            $event->location = $entity;
            $this->eventDispatcher->dispatch('location.created', $event);
        } elseif ($entity->hasChanges()) {
            $this->dataStore->update(
                $this->table,
                $entity->getChangedValues(),
                ['id' => $entity->getId()],
            );

            $event = new \stdClass();
            $event->location = $entity;
            $this->eventDispatcher->dispatch('location.updated', $event);
        }

        $entity->markClean();
        if ($entity->getId() !== null) {
            $this->identityMap[$entity->getId()] = $entity;
        }
    }

    public function delete(EntityInterface $entity): void
    {
        /** @var Location $entity */
        $this->dataStore->delete($this->table, ['id' => $entity->getId()]);

        $event = new \stdClass();
        $event->location = $entity;
        $this->eventDispatcher->dispatch('location.deleted', $event);

        if ($entity->getId() !== null) {
            unset($this->identityMap[$entity->getId()]);
        }
    }

    /**
     * Check whether any service references this location as its default.
     * Used as a precondition check before hard-deleting.
     */
    public function hasServiceReferences(int $locationId): bool
    {
        return $this->dataStore->count('minpin_services', [
            'default_location_id' => $locationId,
        ]) > 0;
    }

    /**
     * Check whether the given location has pending or confirmed reservations.
     * Used as a precondition check before hard-deleting.
     */
    public function hasActiveBookings(int $locationId): bool
    {
        return $this->dataStore->count('minpin_reservations', [
            'location_id' => $locationId,
            'status__in'  => ['pending', 'confirmed'],
        ]) > 0;
    }

    private function hydrate(array $row): Location
    {
        $entity = Location::fromRow($row);
        if ($entity->getId() !== null) {
            $this->identityMap[$entity->getId()] = $entity;
        }
        return $entity;
    }
}
