<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Import;

use MinPin\Core\Contracts\DataStoreInterface;

/** Reads the tables of another plugin by their names without its prefix. Names come from the code only. */
class SourceTables
{
    public function __construct(private readonly DataStoreInterface $store, private readonly string $prefix)
    {
    }

    /** @param list<string> $tables */
    public function have(array $tables): bool
    {
        foreach ($tables as $table) {
            $name = strtr($this->store->tableName($this->prefix . $table), ['\\' => '\\\\', '_' => '\\_', '%' => '\\%']);
            if ($this->store->rawQueryOrFail('SHOW TABLES LIKE %s', [$name]) === []) {
                return false;
            }
        }

        return true;
    }

    /** @return list<array<string, mixed>> */
    public function all(string $table): array
    {
        return $this->after($table, 0, PHP_INT_MAX);
    }

    /** @return list<array<string, mixed>> */
    public function after(string $table, int $id, int $limit): array
    {
        return array_values($this->store->rawQueryOrFail("SELECT * FROM {$this->name($table)} WHERE id > %d ORDER BY id LIMIT %d", [$id, $limit]));
    }

    /**
     * @param list<int> $ids
     * @return list<array<string, mixed>>
     */
    public function where(string $table, string $column, array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));
        if ($ids === []) {
            return [];
        }
        $marks = implode(', ', array_fill(0, count($ids), '%d'));

        return array_values($this->store->rawQueryOrFail("SELECT * FROM {$this->name($table)} WHERE `{$column}` IN ({$marks}) ORDER BY id", $ids));
    }

    /** @param list<string> $values rows with one of them in the column; none: every row */
    public function count(string $table, string $column = '', array $values = []): int
    {
        $where = $values === [] ? '' : " WHERE `{$column}` IN (" . implode(', ', array_fill(0, count($values), '%s')) . ')';

        return (int) ($this->store->rawQueryOrFail("SELECT COUNT(*) AS n FROM {$this->name($table)}{$where}", $values)[0]['n'] ?? 0);
    }

    private function name(string $table): string
    {
        return '`' . $this->store->tableName($this->prefix . $table) . '`';
    }
}
