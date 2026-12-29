<?php

declare(strict_types=1);

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own tables, which WordPress has no functions for; joined to the text are only names of tables and conditions from the code.
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Values go through prepare(); what is joined to the text is names of tables and columns from the code.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Messages for the log and for JSON answers, not HTML.

namespace MinPin\WordPress\DataStore;

use MinPin\Core\Contracts\DataStoreInterface;
use MinPin\Core\Database\TransactionRunner;
use MinPin\Core\Exceptions\DuplicateKeyException;

class WpDataStore implements DataStoreInterface
{
    private \wpdb $wpdb;

    private TransactionRunner $tx;

    /**
     * @param ?TransactionRunner $tx The request's single runner (Plugin::transactionRunner()).
     *                               Null only in unit tests: a private runner over the same $wpdb.
     */
    public function __construct(?\wpdb $wpdb = null, ?TransactionRunner $tx = null)
    {
        $this->wpdb = $wpdb ?? $GLOBALS['wpdb'];
        $this->tx   = $tx ?? new TransactionRunner($this->wpdb);
    }

    public function tableName(string $shortName): string
    {
        return $this->wpdb->prefix . $shortName;
    }

    public function insert(string $table, array $data): int
    {
        $result = $this->write($table, fn (): int|false => $this->wpdb->insert($this->tableName($table), $data));

        if ($result === false) {
            throw new \RuntimeException(
                sprintf('Failed to insert into %s: %s', $table, $this->wpdb->last_error)
            );
        }

        return (int) $this->wpdb->insert_id;
    }

    public function update(string $table, array $data, array $where): int
    {
        $result = $this->write($table, fn (): int|false => $this->wpdb->update($this->tableName($table), $data, $where));

        if ($result === false) {
            throw new \RuntimeException(
                sprintf('Failed to update %s: %s', $table, $this->wpdb->last_error)
            );
        }

        return (int) $result;
    }

    /**
     * Runs one write. A duplicate key (MySQL error 1062) is an answer the callers expect: it is
     * thrown and stays out of the error log. wpdb writes every other failure there as usual.
     *
     * @param \Closure(): (int|false) $statement
     */
    private function write(string $table, \Closure $statement): int|false
    {
        $suppressed = $this->wpdb->suppress_errors(true);
        try {
            $result = $statement();
        } finally {
            $this->wpdb->suppress_errors($suppressed);
        }
        if ($result !== false) {
            return $result;
        }

        $error = (string) $this->wpdb->last_error;
        if (str_contains($error, 'Duplicate entry') || str_contains($error, '1062')) {
            throw new DuplicateKeyException($table, $error);
        }
        if ($error !== '') {
            $this->wpdb->print_error($error);
        }

        return false;
    }

    public function delete(string $table, array $where): int
    {
        $result = $this->wpdb->delete($this->tableName($table), $where);

        if ($result === false) {
            throw new \RuntimeException(
                sprintf('Failed to delete from %s: %s', $table, $this->wpdb->last_error)
            );
        }

        return (int) $result;
    }

    public function get(string $table, int $id): ?array
    {
        $fullTable = $this->tableName($table);
        $sql = $this->wpdb->prepare("SELECT * FROM `{$fullTable}` WHERE id = %d", $id);
        $row = $this->wpdb->get_row($sql, ARRAY_A);

        return is_array($row) ? $row : null;
    }

    public function query(string $table, array $criteria = []): array
    {
        $fullTable = $this->tableName($table);
        $where = $this->buildWhere($criteria);

        $sql = "SELECT * FROM `{$fullTable}`";
        if ($where['clause'] !== '') {
            $sql .= ' WHERE ' . $where['clause'];
        }

        if (isset($criteria['orderby'])) {
            $orderby = sanitize_sql_orderby($criteria['orderby']);
            if ($orderby) {
                $sql .= ' ORDER BY ' . $orderby;
            }
        }

        $allValues = $where['values'];

        if (isset($criteria['limit'])) {
            $sql .= ' LIMIT %d';
            $allValues[] = (int) $criteria['limit'];
            if (isset($criteria['offset'])) {
                $sql .= ' OFFSET %d';
                $allValues[] = (int) $criteria['offset'];
            }
        }

        if (!empty($allValues)) {
            $sql = $this->wpdb->prepare($sql, ...$allValues);
        }

        $results = $this->wpdb->get_results($sql, ARRAY_A);

        return is_array($results) ? $results : [];
    }

    public function count(string $table, array $criteria = []): int
    {
        $fullTable = $this->tableName($table);
        $where = $this->buildWhere($criteria);

        $sql = "SELECT COUNT(*) FROM `{$fullTable}`";
        if ($where['clause'] !== '') {
            $sql .= ' WHERE ' . $where['clause'];
        }

        if (!empty($where['values'])) {
            $sql = $this->wpdb->prepare($sql, ...$where['values']);
        }

        return (int) $this->wpdb->get_var($sql);
    }

    /**
     * Runs $callback($this) through the shared TransactionRunner: opens a
     * transaction at depth 0 and joins the current one otherwise. A throwable rolls
     * back the outermost transaction and is rethrown.
     */
    public function transaction(callable $callback): mixed
    {
        return $this->tx->run(fn (): mixed => $callback($this));
    }

    /**
     * Execute a raw SQL query with prepared arguments.
     *
     * @param string $sql SQL with %s/%d placeholders
     * @param array $args Arguments for prepare()
     * @return array
     */
    public function rawQuery(string $sql, array $args = []): array
    {
        if (!empty($args)) {
            $sql = $this->wpdb->prepare($sql, ...$args);
        }

        $results = $this->wpdb->get_results($sql, ARRAY_A);

        return is_array($results) ? $results : [];
    }

    /**
     * Like rawQuery(), but a failed statement throws instead of reading as an empty result
     *.
     *
     * The statement runs through wpdb::query() and its own result decides:
     * query() returns false without setting last_error when wpdb is not ready or a `query`
     * filter suppresses the statement, and get_results() discards that return value. false, or a
     * non-empty last_error (query() clears it before each statement), throws; 0 is a successful
     * statement that touched no row. Rows come from last_result, as get_results() reads them.
     *
     * @param string $sql SQL with %s/%d placeholders
     * @param array $args Arguments for prepare()
     * @return array<int, array<string, mixed>>
     * @throws \RuntimeException when the statement fails or does not run
     */
    public function rawQueryOrFail(string $sql, array $args = []): array
    {
        if (!empty($args)) {
            $sql = $this->wpdb->prepare($sql, ...$args);
        }
        if (!is_string($sql) || $sql === '') {
            throw new \RuntimeException('Query could not be prepared.');
        }

        $this->wpdb->last_error = '';
        $result = $this->wpdb->query($sql);
        $error  = (string) $this->wpdb->last_error;
        if ($result === false || $error !== '') {
            throw new \RuntimeException(sprintf('Query failed: %s', $error !== '' ? $error : 'the statement did not run'));
        }

        $rows = is_array($this->wpdb->last_result) ? $this->wpdb->last_result : [];

        return array_values(array_map(
            static fn (mixed $row): array => is_object($row) ? get_object_vars($row) : (array) $row,
            $rows,
        ));
    }

    /**
     * Build WHERE clause from criteria array.
     *
     * Supports:
     * - 'key' => 'value' (equals)
     * - 'key' => ['value1', 'value2'] (IN)
     * - 'key__in' => [...] (IN with suffix)
     * - 'key__not_in' => [...] (NOT IN)
     * - 'key__like' => 'value' (LIKE, caller provides % wildcards)
     * - 'key__gte/lte/gt/lt' => scalar (comparison operators)
     * - '__or' => [[...], [...]] (OR-combined arms, AND-joined to the rest)
     * Excludes meta keys: orderby, limit, offset, __or
     *
     * @return array{clause: string, values: array}
     */
    private function buildWhere(array $criteria): array
    {
        $metaKeys = ['orderby', 'limit', 'offset', '__or'];
        $parts = [];
        $values = [];

        // __or block is processed first so that OR clauses and their values precede the
        // scalar/array criteria in both $parts and $values, matching wpdb prepare() order.
        if (!empty($criteria['__or']) && is_array($criteria['__or'])) {
            $armClauses = [];
            foreach ($criteria['__or'] as $arm) {
                if (!is_array($arm)) {
                    throw new \InvalidArgumentException('Each __or arm must be an array.');
                }
                if (array_key_exists('__or', $arm)) {
                    throw new \InvalidArgumentException('Nested __or is not supported.');
                }
                $armBuilt = $this->buildWhere($arm);
                if ($armBuilt['clause'] === '') {
                    continue;
                }
                $armClauses[] = $armBuilt['clause'];
                $values = array_merge($values, $armBuilt['values']);
            }
            if ($armClauses !== []) {
                $parts[] = '(' . implode(' OR ', $armClauses) . ')';
            }
        }

        foreach ($criteria as $key => $value) {
            if (in_array($key, $metaKeys, true)) {
                continue;
            }

            // Detect suffix operator (__in, __not_in, __like, __gte, __lte, __gt, __lt).
            if (preg_match('/^(?P<col>[a-zA-Z_][a-zA-Z0-9_]*?)(?P<op>__in|__not_in|__like|__gte|__lte|__gt|__lt)$/', $key, $m)) {
                $col = $m['col'];
                $op  = $m['op'];

                switch ($op) {
                    case '__in':
                    case '__not_in':
                        if (!is_array($value)) {
                            throw new \InvalidArgumentException(
                                sprintf('%s requires an array value, scalar given for key: %s', $op, $key)
                            );
                        }
                        if (empty($value)) {
                            continue 2; // skip empty list — no SQL emitted
                        }
                        $placeholders = implode(', ', array_fill(0, count($value), '%s'));
                        $parts[] = $op === '__in'
                            ? "`{$col}` IN ({$placeholders})"
                            : "`{$col}` NOT IN ({$placeholders})";
                        $values = array_merge($values, array_values($value));
                        continue 2;

                    case '__like':
                        if (!is_scalar($value)) {
                            throw new \InvalidArgumentException(
                                sprintf('__like requires a scalar value for key: %s', $key)
                            );
                        }
                        $parts[] = "`{$col}` LIKE %s";
                        $values[] = $value;
                        continue 2;

                    case '__gte':
                    case '__lte':
                    case '__gt':
                    case '__lt':
                        if (!is_scalar($value)) {
                            throw new \InvalidArgumentException(
                                sprintf('%s requires a scalar value for key: %s', $op, $key)
                            );
                        }
                        $sym = match ($op) {
                            '__gte' => '>=',
                            '__lte' => '<=',
                            '__gt'  => '>',
                            '__lt'  => '<',
                        };
                        $parts[] = "`{$col}` {$sym} %s";
                        $values[] = $value;
                        continue 2;
                }
            }

            // Fallback: existing equality / IN / NULL handling with column-safety check.
            if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $key)) {
                throw new \InvalidArgumentException(
                    sprintf('Invalid column name: %s', $key)
                );
            }

            if (is_array($value)) {
                if (empty($value)) {
                    continue;
                }
                $placeholders = implode(', ', array_fill(0, count($value), '%s'));
                $parts[] = "`{$key}` IN ({$placeholders})";
                $values = array_merge($values, array_values($value));
            } elseif ($value === null) {
                $parts[] = "`{$key}` IS NULL";
            } else {
                $parts[] = "`{$key}` = %s";
                $values[] = $value;
            }
        }

        return [
            'clause' => implode(' AND ', $parts),
            'values' => $values,
        ];
    }
}
