<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Import;

use MinPin\Core\Contracts\DataStoreInterface;

/** Reads the records another plugin keeps as posts. The plugin may be switched off, so WordPress does not know their types. */
class SourcePosts
{
    private const NOT_KEPT = ['trash', 'auto-draft'];

    public function __construct(private readonly DataStoreInterface $store)
    {
    }

    public function count(string $type): int
    {
        return (int) ($this->store->rawQueryOrFail("SELECT COUNT(*) AS n FROM {$this->table('posts')} WHERE post_type = %s AND post_status NOT IN (%s, %s)", [$type, ...self::NOT_KEPT])[0]['n'] ?? 0);
    }

    /** @return list<array<string, mixed>> */
    public function after(string $type, int $id, int $limit): array
    {
        return array_values($this->store->rawQueryOrFail(
            "SELECT * FROM {$this->table('posts')} WHERE post_type = %s AND post_status NOT IN (%s, %s) AND ID > %d ORDER BY ID LIMIT %d",
            [$type, ...self::NOT_KEPT, $id, $limit],
        ));
    }

    /** @return list<array<string, mixed>> */
    public function all(string $type): array
    {
        return $this->after($type, 0, PHP_INT_MAX);
    }

    /**
     * @param list<int> $ids
     * @return array<int, array<string, mixed>> by id
     */
    public function byIds(string $type, array $ids): array
    {
        return array_column($this->in('posts', 'post_type = %s AND ID', [$type], $ids), null, 'ID');
    }

    /**
     * @param list<int> $parents
     * @return array<int, list<array<string, mixed>>> by the id of the parent
     */
    public function children(string $type, array $parents): array
    {
        return SourceValues::groups($this->in('posts', 'post_type = %s AND post_parent', [$type], $parents), 'post_parent');
    }

    /**
     * @param list<int> $ids
     * @return array<int, array<string, list<mixed>>> post => name => values
     */
    public function meta(array $ids, string $prefix): array
    {
        $meta = array_fill_keys($ids, []);
        foreach ($this->in('postmeta', '(meta_key LIKE %s OR meta_key = %s) AND post_id', [addcslashes($prefix, '_%\\') . '%', '_thumbnail_id'], $ids, 'meta_id') as $row) {
            $value = (string) $row['meta_value'];
            if (preg_match('/^a:\d+:\{/', $value) === 1) {
                $value = @unserialize($value, ['allowed_classes' => false]); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.PHP.DiscouragedPHPFunctions -- lists only, never objects; a broken one is false.
            }
            $meta[(int) $row['post_id']][(string) preg_replace('/^' . preg_quote($prefix, '/') . '/', '', (string) $row['meta_key'])][] = $value;
        }

        return $meta;
    }

    /** @return list<array{id: int, name: string, posts: list<int>}> */
    public function terms(string $taxonomy): array
    {
        $terms = [];
        foreach ($this->store->rawQueryOrFail(
            "SELECT t.term_id AS id, t.name, r.object_id AS post FROM {$this->table('term_taxonomy')} x JOIN {$this->table('terms')} t ON t.term_id = x.term_id"
                . " LEFT JOIN {$this->table('term_relationships')} r ON r.term_taxonomy_id = x.term_taxonomy_id WHERE x.taxonomy = %s ORDER BY t.name, t.term_id",
            [$taxonomy],
        ) as $row) {
            $terms[(int) $row['id']] ??= ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'posts' => []];
            if ($row['post'] !== null) {
                $terms[(int) $row['id']]['posts'][] = (int) $row['post'];
            }
        }

        return array_values($terms);
    }

    /**
     * @param list<mixed> $args
     * @param list<int>   $ids
     * @return list<array<string, mixed>>
     */
    private function in(string $table, string $where, array $args, array $ids, string $order = 'ID'): array
    {
        $ids = array_values(array_unique(array_filter($ids)));
        if ($ids === []) {
            return [];
        }
        $marks = implode(', ', array_fill(0, count($ids), '%d'));

        return array_values($this->store->rawQueryOrFail("SELECT * FROM {$this->table($table)} WHERE {$where} IN ({$marks}) ORDER BY {$order}", [...$args, ...$ids]));
    }

    private function table(string $name): string
    {
        return '`' . $this->store->tableName($name) . '`';
    }
}
