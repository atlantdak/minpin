<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Repositories;

use MinPin\Core\Contracts\DataStoreInterface;
use MinPin\Core\Contracts\EntityInterface;
use MinPin\Core\Contracts\EventDispatcherInterface;
use MinPin\Core\Contracts\RepositoryInterface;
use MinPin\Modules\Appointment\Entities\Employee;
use MinPin\WordPress\Repository\CollectionCriteria;

class EmployeeRepository implements RepositoryInterface
{
    private string $table = 'minpin_employees';

    /** @var array<int, Employee> */
    private array $identityMap = [];

    public function __construct(
        private readonly DataStoreInterface $dataStore,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly ?ServiceEmployeeRepository $serviceEmployeeRepo = null,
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
     * Batch-fetch employees by a list of IDs.
     *
     * Returns a map of employeeId => Employee for IDs that exist; missing IDs are
     * omitted. Single `id__in` query (no N+1) with identity-map reuse. Used by the
     * EntityLabelResolver to resolve reservation employee names.
     *
     * @param int[] $ids
     * @return array<int, Employee>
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
                $employee = $this->hydrate($row);
                if ($employee->getId() !== null) {
                    $result[$employee->getId()] = $employee;
                }
            }
        }

        return $result;
    }

    /**
     * The employee a WordPress user is linked to — the only way the plugin resolves "which employee
     * is this user" (capability spec D6). Null for a non-positive id, for no link, and for
     * more than one link: an ambiguous link must grant nothing.
     */
    public function findByUserId(int $userId): ?Employee
    {
        if ($userId <= 0) {
            return null;
        }

        $rows = $this->dataStore->query($this->table, ['wp_user_id' => $userId, 'limit' => 2]);
        if (count($rows) !== 1) {
            return null;
        }

        return $this->hydrate($rows[0]);
    }

    /**
     * findByUserId() as a locking read (LOCK IN SHARE MODE) inside the caller's transaction
     *: the linked row stays locked until that transaction ends, so an
     * unlink, re-link or trash of it waits for the caller's commit. Same null rules as
     * findByUserId(). The identity map is neither read nor changed. A failed read throws.
     *
     * @throws \RuntimeException when the locking read fails
     */
    public function lockByUserIdForShare(int $userId): ?Employee
    {
        if ($userId <= 0) {
            return null;
        }

        $table = $this->dataStore->tableName($this->table);
        $rows  = $this->dataStore->rawQueryOrFail(
            "SELECT * FROM `{$table}` WHERE wp_user_id = %d LIMIT 2 LOCK IN SHARE MODE",
            [$userId],
        );

        return count($rows) === 1 ? Employee::fromRow($rows[0]) : null;
    }

    /**
     * Compare-and-set of the account link (decision 23 of the M4–M5 plan). The WHERE carries the
     * value the caller saw — wpdb turns a null into IS NULL — so a concurrent link or unlink makes
     * this affect 0 rows instead of silently overwriting. Evicts the identity map either way.
     */
    public function swapWpUserId(int $employeeId, ?int $expected, ?int $new): bool
    {
        unset($this->identityMap[$employeeId]);

        return $this->dataStore->update($this->table, ['wp_user_id' => $new], ['id' => $employeeId, 'wp_user_id' => $expected]) === 1;
    }

    public function findAll(array $criteria = []): array
    {
        $search = null;
        if (isset($criteria['search'])) {
            $search = $criteria['search'];
            unset($criteria['search']);
        }
        $searchEmail = self::takeSearchEmail($criteria);

        $criteria = self::resolveOnlyIds($this->resolveServiceFilter($criteria));
        $criteria = $this->resolveLocationFilter($criteria);
        $criteria = CollectionCriteria::normalize($criteria);

        if ($search !== null && $search !== '') {
            return $this->findAllWithSearch($search, $criteria, $searchEmail);
        }

        $rows = $this->dataStore->query($this->table, $criteria);
        return array_map(fn (array $row): Employee => $this->hydrate($row), $rows);
    }

    private const ALLOWED_ORDER_COLUMNS = ['name', 'email', 'sort_order', 'is_active', 'created_at'];

    /** @return Employee[] */
    private function findAllWithSearch(string $search, array $criteria, bool $searchEmail = false): array
    {
        $fullTable = $this->dataStore->tableName($this->table);
        [$where, $args] = self::searchCondition($search, $searchEmail);
        $sql = "SELECT * FROM `{$fullTable}` WHERE {$where}";

        if (isset($criteria['is_active'])) {
            $sql .= ' AND is_active = %s';
            $args[] = $criteria['is_active'];
        }

        if (isset($criteria['status'])) {
            $statuses = (array) $criteria['status'];
            if (!empty($statuses)) {
                $placeholders = implode(', ', array_fill(0, count($statuses), '%s'));
                $sql .= " AND status IN ({$placeholders})";
                $args = array_merge($args, $statuses);
            }
        }

        if (isset($criteria['default_location_id'])) {
            $sql .= ' AND default_location_id = %d';
            $args[] = (int) $criteria['default_location_id'];
        }

        if (isset($criteria['id__in'])) {
            $ids = (array) $criteria['id__in'];
            if (!empty($ids)) {
                $placeholders = implode(', ', array_fill(0, count($ids), '%d'));
                $sql .= " AND id IN ({$placeholders})";
                $args = array_merge($args, array_map('intval', $ids));
            } else {
                // No employees match service filter — return nothing
                $sql .= ' AND 1=0';
            }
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
        return array_map(fn (array $row): Employee => $this->hydrate($row), $rows);
    }

    /**
     * Search matches the email only when the caller says the viewer may read it (criteria key
     * `search_email`). By default — and for the public catalogue — it matches the name alone, so a
     * search cannot confirm a hidden email.
     *
     * @param array<string, mixed> $criteria
     */
    private static function takeSearchEmail(array &$criteria): bool
    {
        $searchEmail = ($criteria['search_email'] ?? false) === true;
        unset($criteria['search_email']);

        return $searchEmail;
    }

    /** @return array{string, list<string>} */
    private static function searchCondition(string $search, bool $searchEmail): array
    {
        $like = '%' . $search . '%';

        return $searchEmail
            ? ['(name LIKE %s OR email LIKE %s)', [$like, $like]]
            : ['(name LIKE %s)', [$like]];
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
        $searchEmail = self::takeSearchEmail($criteria);

        $criteria = self::resolveOnlyIds($this->resolveServiceFilter($criteria));
        $criteria = $this->resolveLocationFilter($criteria);
        $criteria = CollectionCriteria::normalize($criteria);
        unset($criteria['limit'], $criteria['offset'], $criteria['orderby']);

        if ($search !== null && $search !== '') {
            return $this->countWithSearch((string) $search, $criteria, $searchEmail);
        }

        return $this->dataStore->count($this->table, $criteria);
    }

    private function countWithSearch(string $search, array $criteria, bool $searchEmail = false): int
    {
        $fullTable = $this->dataStore->tableName($this->table);
        [$where, $args] = self::searchCondition($search, $searchEmail);
        $sql = "SELECT COUNT(*) AS c FROM `{$fullTable}` WHERE {$where}";

        if (isset($criteria['is_active'])) {
            $sql .= ' AND is_active = %s';
            $args[] = $criteria['is_active'];
        }

        if (isset($criteria['status'])) {
            $statuses = (array) $criteria['status'];
            if (!empty($statuses)) {
                $placeholders = implode(', ', array_fill(0, count($statuses), '%s'));
                $sql .= " AND status IN ({$placeholders})";
                $args = array_merge($args, $statuses);
            }
        }

        if (isset($criteria['default_location_id'])) {
            $sql .= ' AND default_location_id = %d';
            $args[] = (int) $criteria['default_location_id'];
        }

        if (isset($criteria['id__in'])) {
            $ids = (array) $criteria['id__in'];
            if (!empty($ids)) {
                $placeholders = implode(', ', array_fill(0, count($ids), '%d'));
                $sql .= " AND id IN ({$placeholders})";
                $args = array_merge($args, array_map('intval', $ids));
            } else {
                $sql .= ' AND 1=0';
            }
        }

        $rows = $this->dataStore->rawQuery($sql, $args);
        return isset($rows[0]['c']) ? (int) $rows[0]['c'] : 0;
    }

    public function save(EntityInterface $entity): void
    {
        /** @var Employee $entity */
        if ($entity->isNew()) {
            $data = $entity->toArray();
            unset($data['id'], $data['created_at'], $data['updated_at']);

            $id = $this->dataStore->insert($this->table, $data);
            $entity->setId($id);

            $event = new \stdClass();
            $event->employee = $entity;
            $this->eventDispatcher->dispatch('employee.created', $event);
        } elseif ($entity->hasChanges()) {
            $this->dataStore->update(
                $this->table,
                $entity->getChangedValues(),
                ['id' => $entity->getId()],
            );

            $event = new \stdClass();
            $event->employee = $entity;
            $this->eventDispatcher->dispatch('employee.updated', $event);
        }

        $entity->markClean();
        if ($entity->getId() !== null) {
            $this->identityMap[$entity->getId()] = $entity;
        }
    }

    /**
     * save() for a scoped user's edit of their own record.
     *
     * In one transaction the row is read FOR UPDATE and must still be linked to $wpUserId and
     * published; an unlink, re-link or trash committed after the caller's ownership check is seen
     * here, and one that comes later waits for this commit. The UPDATE repeats both conditions in
     * its WHERE, so a record that lost them is never written. False when the record is no longer
     * the user's published record: nothing was written. A failed statement throws and rolls back.
     *
     * @throws \RuntimeException when a statement fails
     */
    public function saveOwnPublished(Employee $employee, int $wpUserId): bool
    {
        $id = $employee->getId();
        if ($id === null || $wpUserId <= 0) {
            return false;
        }

        $written = $this->dataStore->transaction(function () use ($employee, $id, $wpUserId): bool {
            $table = $this->dataStore->tableName($this->table);
            $rows  = $this->dataStore->rawQueryOrFail(
                "SELECT id, wp_user_id, status FROM `{$table}` WHERE id = %d FOR UPDATE",
                [$id],
            );
            $row = isset($rows[0]) && is_array($rows[0]) ? $rows[0] : null;
            if (
                $row === null
                || !isset($row['wp_user_id'])
                || $row['wp_user_id'] === ''
                || (int) $row['wp_user_id'] !== $wpUserId
                || ($row['status'] ?? null) !== 'published'
            ) {
                return false;
            }
            if ($employee->hasChanges()) {
                $this->dataStore->update(
                    $this->table,
                    $employee->getChangedValues(),
                    ['id' => $id, 'wp_user_id' => $wpUserId, 'status' => 'published'],
                );
            }

            return true;
        });
        if ($written !== true) {
            unset($this->identityMap[$id]);
            return false;
        }

        if ($employee->hasChanges()) {
            $event = new \stdClass();
            $event->employee = $employee;
            $this->eventDispatcher->dispatch('employee.updated', $event);
        }
        $employee->markClean();
        $this->identityMap[$id] = $employee;

        return true;
    }

    public function delete(EntityInterface $entity): void
    {
        /** @var Employee $entity */
        $this->dataStore->delete($this->table, ['id' => $entity->getId()]);

        $event = new \stdClass();
        $event->employee = $entity;
        $this->eventDispatcher->dispatch('employee.deleted', $event);

        if ($entity->getId() !== null) {
            unset($this->identityMap[$entity->getId()]);
        }
    }

    /**
     * Check whether the given employee has pending or confirmed bookings.
     * Used as a precondition check before hard-deleting.
     */
    public function hasActiveBookings(int $employeeId): bool
    {
        return $this->dataStore->count('minpin_bookings', [
            'employee_id' => $employeeId,
            'status__in'  => ['pending', 'confirmed'],
        ]) > 0;
    }

    private function hydrate(array $row): Employee
    {
        $entity = Employee::fromRow($row);
        if ($entity->getId() !== null) {
            $this->identityMap[$entity->getId()] = $entity;
        }
        return $entity;
    }

    /**
     * If `service_id` is in criteria, resolve it to an id__in filter via the
     * service_employees join table. If no employees exist for that service the
     * result set will be empty (id__in with an empty list).
     *
     * @param array<string, mixed> $criteria
     * @return array<string, mixed>
     */
    private function resolveServiceFilter(array $criteria): array
    {
        if (!isset($criteria['service_id'])) {
            return $criteria;
        }

        $serviceId = (int) $criteria['service_id'];
        unset($criteria['service_id']);

        if ($this->serviceEmployeeRepo !== null) {
            $employeeIds = $this->serviceEmployeeRepo->findEmployeeIdsForService($serviceId);
        } else {
            $employeeIds = [];
        }

        $criteria['id__in'] = empty($employeeIds) ? [0] : $employeeIds;
        return $criteria;
    }

    /**
     * `only_ids` narrows the result to these employees, on top of every other filter; an empty
     * list matches no one.
     *
     * @param array<string, mixed> $criteria
     * @return array<string, mixed>
     */
    private static function resolveOnlyIds(array $criteria): array
    {
        if (!array_key_exists('only_ids', $criteria)) {
            return $criteria;
        }

        $only = array_map('intval', (array) $criteria['only_ids']);
        unset($criteria['only_ids']);
        if (isset($criteria['id__in'])) {
            $only = array_values(array_intersect($only, array_map('intval', (array) $criteria['id__in'])));
        }
        $criteria['id__in'] = $only === [] ? [0] : $only;

        return $criteria;
    }

    /**
     * Map `location_id` to `default_location_id` equality filter.
     *
     * @param array<string, mixed> $criteria
     * @return array<string, mixed>
     */
    private function resolveLocationFilter(array $criteria): array
    {
        if (!isset($criteria['location_id'])) {
            return $criteria;
        }

        $criteria['default_location_id'] = (int) $criteria['location_id'];
        unset($criteria['location_id']);
        return $criteria;
    }
}
