<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Repositories;

use MinPin\Core\Contracts\DataStoreInterface;

class ServiceEmployeeRepository
{
    private string $table = 'minpin_service_employees';

    public function __construct(
        private readonly DataStoreInterface $dataStore,
    ) {
    }

    public function findByService(int $serviceId): array
    {
        return $this->dataStore->query($this->table, ['service_id' => $serviceId]);
    }

    public function findByEmployee(int $employeeId): array
    {
        return $this->dataStore->query($this->table, ['employee_id' => $employeeId]);
    }

    public function hasVariationForEmployee(int $serviceId, int $employeeId): bool
    {
        return $this->dataStore->count($this->table, [
            'service_id' => $serviceId,
            'employee_id' => $employeeId,
        ]) > 0;
    }

    public function getOverridesForEmployee(int $serviceId, int $employeeId): ?array
    {
        $rows = $this->dataStore->query($this->table, [
            'service_id' => $serviceId,
            'employee_id' => $employeeId,
        ]);
        return !empty($rows) ? $rows[0] : null;
    }

    /**
     * The service is done by these employees and no one else.
     *
     * @param int[] $employeeIds
     */
    public function syncForService(int $serviceId, array $employeeIds): void
    {
        $this->sync('service_id', $serviceId, 'employee_id', $employeeIds);
    }

    /**
     * A link that stays is not touched: it holds the employee's own price, duration and capacity.
     *
     * @param int[] $ids
     */
    private function sync(string $ownerColumn, int $ownerId, string $column, array $ids): void
    {
        $ids  = array_values(array_unique(array_map('intval', $ids)));
        $kept = [];
        foreach ($this->dataStore->query($this->table, [$ownerColumn => $ownerId]) as $row) {
            if (in_array((int) $row[$column], $ids, true)) {
                $kept[] = (int) $row[$column];
            } else {
                $this->dataStore->delete($this->table, ['id' => (int) $row['id']]);
            }
        }
        foreach (array_diff($ids, $kept) as $id) {
            $this->dataStore->insert($this->table, [$ownerColumn => $ownerId, $column => $id]);
        }
    }

    /**
     * Own price, duration and capacity of the employees of a service. Who is not listed has none.
     *
     * @param array<int, array<string, int|string|null>> $overrides employee id => columns
     */
    public function setOverrides(int $serviceId, array $overrides): void
    {
        $none = array_fill_keys(['price_override', 'duration_override', 'min_capacity_override', 'max_capacity_override'], null);
        foreach ($this->findByService($serviceId) as $row) {
            $this->dataStore->update($this->table, ($overrides[(int) $row['employee_id']] ?? []) + $none, ['id' => (int) $row['id']]);
        }
    }

    /** The other employee does the same services on the same terms. */
    public function copyLinks(int $fromEmployeeId, int $toEmployeeId): void
    {
        foreach ($this->findByEmployee($fromEmployeeId) as $row) {
            unset($row['id']);
            $this->dataStore->insert($this->table, ['employee_id' => $toEmployeeId] + $row);
        }
    }

    public function hasAnyForService(int $serviceId): bool
    {
        return $this->dataStore->count($this->table, ['service_id' => $serviceId]) > 0;
    }

    /** @return int[] */
    public function findServiceIdsForEmployee(int $employeeId): array
    {
        $rows = $this->dataStore->query($this->table, ['employee_id' => $employeeId]);
        return array_map(fn(array $r): int => (int) $r['service_id'], $rows);
    }

    /**
     * Service ids of many employees in one query, in the order of the catalogue.
     *
     * @param int[] $employeeIds
     * @return array<int, list<int>> employee id => service ids
     */
    public function findServiceIdsForEmployees(array $employeeIds, bool $publishedOnly = false): array
    {
        if ($employeeIds === []) {
            return [];
        }
        $links    = $this->dataStore->tableName($this->table);
        $services = $this->dataStore->tableName('minpin_services');
        $marks    = implode(', ', array_fill(0, count($employeeIds), '%d'));
        $rows     = $this->dataStore->rawQuery(
            "SELECT l.employee_id, l.service_id FROM `{$links}` l INNER JOIN `{$services}` s ON s.id = l.service_id
            WHERE l.employee_id IN ({$marks})" . ($publishedOnly ? " AND s.status = 'published'" : '') . '
            ORDER BY s.sort_order ASC, s.id ASC',
            array_map('intval', array_values($employeeIds)),
        );

        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row['employee_id']][] = (int) $row['service_id'];
        }

        return $out;
    }

    /**
     * Employees who do at least one published service.
     *
     * @return list<int>
     */
    public function findBookableEmployeeIds(): array
    {
        $links    = $this->dataStore->tableName($this->table);
        $services = $this->dataStore->tableName('minpin_services');
        $rows     = $this->dataStore->rawQuery(
            "SELECT DISTINCT l.employee_id FROM `{$links}` l INNER JOIN `{$services}` s ON s.id = l.service_id WHERE s.status = 'published'",
        );

        return array_values(array_map(static fn (array $r): int => (int) $r['employee_id'], $rows));
    }

    /**
     * The employee does these services and no others.
     *
     * @param int[] $serviceIds
     */
    public function syncForEmployee(int $employeeId, array $serviceIds): void
    {
        $this->sync('employee_id', $employeeId, 'service_id', $serviceIds);
    }

    /** @return int[] */
    public function findEmployeeIdsForService(int $serviceId): array
    {
        $rows = $this->dataStore->query($this->table, ['service_id' => $serviceId]);
        return array_map(fn(array $r): int => (int) $r['employee_id'], $rows);
    }
}
