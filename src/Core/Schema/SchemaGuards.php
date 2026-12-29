<?php

declare(strict_types=1);

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Our own tables, or the database server itself: WordPress has no functions for them.
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Values go through prepare(); what is joined to the text is names of tables and columns from the code.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Messages for the log and for JSON answers, not HTML.

namespace MinPin\Core\Schema;

/**
 * Introspection helpers for idempotent schema upgrades.
 *
 * Each check is one COUNT(*) query using the global $wpdb. Callers use these before emitting
 * ALTER statements so a partially-failed upgrade can re-run.
 *
 * A probe that fails throws a \RuntimeException instead of answering "no":
 * a COUNT(*) always returns one row, so a null result or an error means the question
 * was not answered, and a migration that skipped a step on that answer could certify a table it
 * never checked. SchemaManager::apply() treats the throw as a failed upgrade.
 */
class SchemaGuards
{
    /** @throws \RuntimeException when the probe fails */
    public static function tableExists(string $table): bool
    {
        /** @var \wpdb $wpdb */
        global $wpdb;
        $sql = $wpdb->prepare(
            'SELECT COUNT(*) FROM information_schema.TABLES '
            . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s',
            $wpdb->prefix . $table
        );
        return self::count($sql) > 0;
    }

    /**
     * True when the table exists and uses InnoDB, the transactional engine whose row locks and
     * rollback the scope guarantees rely on.
     *
     * @throws \RuntimeException when the probe fails
     */
    public static function tableIsInnoDb(string $table): bool
    {
        /** @var \wpdb $wpdb */
        global $wpdb;
        $sql = $wpdb->prepare(
            'SELECT COUNT(*) FROM information_schema.TABLES '
            . "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND UPPER(ENGINE) = 'INNODB'",
            $wpdb->prefix . $table
        );
        return self::count($sql) > 0;
    }

    /**
     * True when at least one row of the table matches $condition, a constant SQL condition
     * written in code (never user input).
     *
     * @throws \RuntimeException when the probe fails
     */
    public static function hasRowsWhere(string $table, string $condition): bool
    {
        /** @var \wpdb $wpdb */
        global $wpdb;
        $full = $wpdb->prefix . $table;
        return self::count("SELECT COUNT(*) FROM `{$full}` WHERE {$condition}") > 0;
    }

    /** @throws \RuntimeException when the probe fails */
    public static function columnExists(string $table, string $column): bool
    {
        /** @var \wpdb $wpdb */
        global $wpdb;
        $sql = $wpdb->prepare(
            'SELECT COUNT(*) FROM information_schema.COLUMNS '
            . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = %s',
            $wpdb->prefix . $table,
            $column
        );
        return self::count($sql) > 0;
    }

    /** @throws \RuntimeException when the probe fails */
    public static function indexExists(string $table, string $indexName): bool
    {
        /** @var \wpdb $wpdb */
        global $wpdb;
        $sql = $wpdb->prepare(
            'SELECT COUNT(*) FROM information_schema.STATISTICS '
            . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND INDEX_NAME = %s',
            $wpdb->prefix . $table,
            $indexName
        );
        return self::count($sql) > 0;
    }

    /**
     * True when the index exists and enforces uniqueness (every column of it NON_UNIQUE = 0).
     *
     * @throws \RuntimeException when the probe fails
     */
    public static function indexIsUnique(string $table, string $indexName): bool
    {
        /** @var \wpdb $wpdb */
        global $wpdb;
        $sql = $wpdb->prepare(
            'SELECT COUNT(*) FROM information_schema.STATISTICS '
            . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND INDEX_NAME = %s AND NON_UNIQUE = 0',
            $wpdb->prefix . $table,
            $indexName
        );
        return self::count($sql) > 0;
    }

    /**
     * Runs a COUNT(*) probe through wpdb::query() and judges it by that call's own result.
     *
     * get_var() is not used: it discards query()'s return value and
     * reads $wpdb->last_result, and a query that WordPress suppresses (connection not ready, an
     * emptied `query` filter) returns false before that result is cleared, so get_var() would
     * hand back the previous query's answer. Here the result is cleared first, query() must
     * succeed with exactly one row, and that row must hold one non-negative integer count.
     *
     * @throws \RuntimeException when the probe fails
     */
    private static function count(mixed $sql): int
    {
        /** @var \wpdb $wpdb */
        global $wpdb;
        if (!is_string($sql) || $sql === '') {
            throw new \RuntimeException('Schema probe could not be prepared.');
        }
        $wpdb->last_error  = '';
        $wpdb->last_result = [];
        $rows   = $wpdb->query($sql);
        $error  = (string) $wpdb->last_error;
        $result = $wpdb->last_result;
        if ($rows === false || $error !== '') {
            throw new \RuntimeException(sprintf('Schema probe failed: %s', $error !== '' ? $error : 'query failed'));
        }
        if ($rows !== 1 || !is_array($result) || count($result) !== 1) {
            throw new \RuntimeException('Schema probe failed: expected exactly one fresh row.');
        }
        // The row must be a real record (object or array): casting a scalar would turn '0'
        // into ['0'] and let it pass as a count.
        $first = reset($result);
        if (!is_object($first) && !is_array($first)) {
            throw new \RuntimeException('Schema probe failed: the row is not a record.');
        }
        $row    = array_values((array) $first);
        $value  = count($row) === 1 ? $row[0] : null;
        $digits = is_int($value) ? (string) $value : $value;
        // \A…\z, not ^…$: `$` also matches before a trailing newline.
        if (!is_string($digits) || preg_match('/\A[0-9]+\z/', $digits) !== 1) {
            throw new \RuntimeException('Schema probe failed: the count is not a non-negative integer.');
        }

        return (int) $digits;
    }
}
