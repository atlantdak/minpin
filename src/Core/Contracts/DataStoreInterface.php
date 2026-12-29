<?php
declare(strict_types=1);
namespace MinPin\Core\Contracts;

interface DataStoreInterface
{
    public function tableName(string $shortName): string;
    public function insert(string $table, array $data): int;
    public function update(string $table, array $data, array $where): int;
    public function delete(string $table, array $where): int;
    public function get(string $table, int $id): ?array;
    public function query(string $table, array $criteria = []): array;
    public function count(string $table, array $criteria = []): int;
    public function transaction(callable $callback): mixed;
    public function rawQuery(string $sql, array $args = []): array;

    /**
     * rawQuery() that throws a \RuntimeException when the statement fails (a lock wait timeout,
     * a deadlock), where rawQuery() would return an empty result. For writes and locking reads
     * whose failure must abort the transaction instead of looking like "no rows".
     *
     * @return array<int, array<string, mixed>>
     */
    public function rawQueryOrFail(string $sql, array $args = []): array;
}
