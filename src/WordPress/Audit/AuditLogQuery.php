<?php

declare(strict_types=1);

namespace MinPin\WordPress\Audit;

use MinPin\Core\Contracts\DataStoreInterface;

/** Reads minpin_activity_log a page at a time; every filter has an index that ends with created_at. */
final class AuditLogQuery
{
    public function __construct(private readonly DataStoreInterface $store)
    {
    }

    /**
     * @param array<string, mixed> $filters criteria()
     * @return list<array<string, mixed>> newest first
     */
    public function page(array $filters, int $page, int $perPage): array
    {
        [$where, $args] = $this->where($filters);
        $table          = $this->store->tableName('minpin_activity_log');

        // The ids come from an index alone, so a far page does not read the rows it skips.
        return array_values($this->store->rawQueryOrFail(
            "SELECT l.* FROM `{$table}` l JOIN (
                SELECT id FROM `{$table}`{$where} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d
             ) p ON p.id = l.id ORDER BY l.created_at DESC, l.id DESC",
            [...$args, $perPage, ($page - 1) * $perPage],
        ));
    }

    /** @param array<string, mixed> $filters */
    public function count(array $filters): int
    {
        [$where, $args] = $this->where($filters);
        $table          = $this->store->tableName('minpin_activity_log');

        return (int) ($this->store->rawQueryOrFail("SELECT COUNT(*) AS total FROM `{$table}`{$where}", $args)[0]['total'] ?? 0);
    }

    /** @return array{user_ids: list<int>, entity_types: list<string>, actions: list<string>} what the log holds, for the filters */
    public function choices(): array
    {
        $table  = $this->store->tableName('minpin_activity_log');
        $values = fn (string $column, string $where = ''): array => array_column(
            $this->store->rawQueryOrFail("SELECT DISTINCT {$column} AS v FROM `{$table}`{$where} ORDER BY v"),
            'v',
        );

        return [
            'user_ids'     => array_values(array_filter(array_map('intval', $values('user_id', " WHERE actor_type = 'user'")))),
            'entity_types' => $values('entity_type'),
            'actions'      => $values('action'),
        ];
    }

    /** The name the log kept for an account that is gone. */
    public function storedName(int $userId): string
    {
        $table = $this->store->tableName('minpin_activity_log');

        return (string) ($this->store->rawQueryOrFail(
            "SELECT user_name FROM `{$table}` WHERE actor_type = 'user' AND user_id = %d ORDER BY created_at DESC LIMIT 1",
            [$userId],
        )[0]['user_name'] ?? '');
    }

    /**
     * @param array{actor_type?: string, user_id?: int, entity_type?: string, entity_id?: int, action?: string, from_gmt?: string, before_gmt?: string} $filters
     * @return array{0: string, 1: list<int|string>}
     */
    private function where(array $filters): array
    {
        $parts = [];
        $args  = [];
        foreach ([
            'actor_type'  => 'actor_type = %s',
            'user_id'     => 'user_id = %d',
            'entity_type' => 'entity_type = %s',
            'entity_id'   => 'entity_id = %d',
            'action'      => 'action = %s',
            'from_gmt'    => 'created_at >= %s',
            'before_gmt'  => 'created_at < %s',
        ] as $name => $condition) {
            if (isset($filters[$name])) {
                $parts[] = $condition;
                $args[]  = $filters[$name];
            }
        }

        return [$parts === [] ? '' : ' WHERE ' . implode(' AND ', $parts), $args];
    }
}
