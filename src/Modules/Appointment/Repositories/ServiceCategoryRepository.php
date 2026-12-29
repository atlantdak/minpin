<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Repositories;

use MinPin\Core\Contracts\DataStoreInterface;
use MinPin\Modules\Appointment\Entities\ServiceCategory;

class ServiceCategoryRepository
{
    private const TABLE = 'minpin_service_categories';

    public function __construct(private readonly DataStoreInterface $dataStore)
    {
    }

    /** @return ServiceCategory[] In the order the owner set. */
    public function findAll(): array
    {
        return $this->select('');
    }

    /** @return list<array{id: int, name: string}> categories customers can find a service in */
    public function namesInUse(): array
    {
        $services = $this->dataStore->tableName('minpin_services');

        return array_map(
            static fn (ServiceCategory $c): array => ['id' => $c->id, 'name' => $c->name],
            $this->select("WHERE EXISTS (SELECT 1 FROM `{$services}` p WHERE p.category_id = c.id AND p.status = 'published')"),
        );
    }

    public function findById(int $id): ?ServiceCategory
    {
        return $this->select('WHERE c.id = %d', [$id])[0] ?? null;
    }

    /** Compared by the column's collation, so "hair" finds "Hair". */
    public function findByName(string $name): ?ServiceCategory
    {
        return $this->select('WHERE c.name = %s', [$name])[0] ?? null;
    }

    /** A new category goes to the end of the list. */
    public function create(string $name): ServiceCategory
    {
        return $this->dataStore->transaction(function () use ($name): ServiceCategory {
            $table = $this->dataStore->tableName(self::TABLE);
            $rows  = $this->dataStore->rawQueryOrFail("SELECT COALESCE(MAX(sort_order), -1) + 1 AS next FROM `{$table}`");
            $id    = $this->dataStore->insert(self::TABLE, ['name' => $name, 'sort_order' => (int) $rows[0]['next']]);

            return $this->mustFind($id);
        });
    }

    public function rename(int $id, string $name): ServiceCategory
    {
        $this->dataStore->update(self::TABLE, ['name' => $name], ['id' => $id]);

        return $this->mustFind($id);
    }

    /** Services of the category stay, without a category. */
    public function delete(int $id): void
    {
        $this->dataStore->transaction(function () use ($id): void {
            $services = $this->dataStore->tableName('minpin_services');
            // updated_at = updated_at: the service itself was not edited.
            $this->dataStore->rawQueryOrFail(
                "UPDATE `{$services}` SET category_id = NULL, updated_at = updated_at WHERE category_id = %d",
                [$id],
            );
            $this->dataStore->delete(self::TABLE, ['id' => $id]);
        });
    }

    /**
     * Put the categories in the given order.
     *
     * @param int[] $ids Every category exactly once.
     * @return bool False when the list does not match the stored categories (someone added or
     *              deleted one meanwhile); nothing is written then.
     */
    public function reorder(array $ids): bool
    {
        return $this->dataStore->transaction(function () use ($ids): bool {
            $table  = $this->dataStore->tableName(self::TABLE);
            $stored = array_map(
                static fn (array $row): int => (int) $row['id'],
                $this->dataStore->rawQueryOrFail("SELECT id FROM `{$table}` ORDER BY id FOR UPDATE"),
            );
            $given = $ids;
            sort($given);
            sort($stored);
            if ($given !== $stored) {
                return false;
            }
            foreach (array_values($ids) as $position => $id) {
                $this->dataStore->update(self::TABLE, ['sort_order' => $position], ['id' => $id]);
            }

            return true;
        });
    }

    private function mustFind(int $id): ServiceCategory
    {
        return $this->findById($id) ?? throw new \RuntimeException('The service category could not be read back.');
    }

    /**
     * @param array<int, mixed> $args
     * @return ServiceCategory[]
     */
    private function select(string $where, array $args = []): array
    {
        $categories = $this->dataStore->tableName(self::TABLE);
        $services   = $this->dataStore->tableName('minpin_services');

        return array_map(
            ServiceCategory::fromRow(...),
            $this->dataStore->rawQueryOrFail(
                "SELECT c.id, c.name, c.sort_order,
                    (SELECT COUNT(*) FROM `{$services}` s WHERE s.category_id = c.id AND s.status <> 'trashed') AS services_count
                FROM `{$categories}` c {$where} ORDER BY c.sort_order ASC, c.id ASC",
                $args,
            ),
        );
    }
}
