<?php

declare(strict_types=1);

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own tables, which WordPress has no functions for; joined to the text are only names of tables and conditions from the code.
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Values go through prepare(); what is joined to the text is names of tables and columns from the code.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Messages for the log and for JSON answers, not HTML.

namespace MinPin\Core\Schema;

use MinPin\Core\Contracts\TableSchemaInterface;
use MinPin\Core\Log;

class SchemaManager
{
    /** @var TableSchemaInterface[] */
    private array $schemas = [];

    /** @param (\Closure(string): mixed)|null $dbDelta defaults to WordPress dbDelta() */
    public function __construct(private readonly ?\Closure $dbDelta = null)
    {
    }

    private function runDbDelta(string $sql): void
    {
        if ($this->dbDelta !== null) {
            ($this->dbDelta)($sql);
            return;
        }
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }

    public function registerSchema(TableSchemaInterface $schema): void
    {
        $this->schemas[$schema->getTableName()] = $schema;
    }

    /**
     * @param TableSchemaInterface[] $schemas
     */
    public function registerSchemas(array $schemas): void
    {
        foreach ($schemas as $schema) {
            $this->registerSchema($schema);
        }
    }

    /**
     * Apply all registered schemas using dbDelta. Called on plugin activation.
     */
    public function applyAll(): void
    {
        foreach ($this->schemas as $schema) {
            $this->apply($schema);
        }
    }

    /**
     * Statements, dbDelta and the post-condition. Returns normally only when the version may be
     * recorded; throws otherwise.
     *
     * @throws \RuntimeException
     */
    private function applyChecked(TableSchemaInterface $schema, string $currentVersion): void
    {
        /** @var \wpdb $wpdb */
        global $wpdb;

        $prefix = $wpdb->prefix;
        $charset = $wpdb->get_charset_collate();

        foreach ($this->upgradeStatementsFor($schema, $currentVersion, $prefix, $charset) as $sql) {
            $result = $wpdb->query($sql);
            if ($result === false) {
                throw new \RuntimeException(sprintf('statement failed: %s', $wpdb->last_error));
            }
        }

        $this->runDbDelta($schema->getCreateSql($prefix, $charset));

        if ($schema instanceof AbstractTableSchema && !$schema->isUpgradeComplete($currentVersion)) {
            throw new \RuntimeException('post-condition not met, version not recorded');
        }
    }

    /**
     * Apply a single schema if its version has changed.
     *
     * The version is recorded only after every statement succeeded and the schema's
     * post-condition holds. A failed introspection probe (SchemaGuards throws) is a failed
     * upgrade too: it never reads as "no", so it cannot skip a
     * security-relevant step and still record the version.
     */
    public function apply(TableSchemaInterface $schema): void
    {
        $optionKey = 'minpin_table_version_' . $schema->getTableName();
        $currentVersion = (string) get_option($optionKey, '');

        if ($currentVersion === $schema->getVersion()) {
            return;
        }

        try {
            $this->applyChecked($schema, $currentVersion);
        } catch (\Throwable $e) {
            Log::error(sprintf(
                'MinPin schema upgrade failed for %s: %s',
                $schema->getTableName(),
                $e->getMessage()
            ));
            return; // Do not update version on failure
        }

        update_option($optionKey, $schema->getVersion());
    }

    /**
     * Statements to run before dbDelta. A known stored version gets its upgrade path; a table
     * that exists with no recorded version gets the schema's unversioned-table statements, so a
     * lost version option cannot skip a security-relevant clean-up.
     *
     * @return string[]
     * @throws \RuntimeException when an introspection probe fails
     */
    public function upgradeStatementsFor(
        TableSchemaInterface $schema,
        string $currentVersion,
        string $prefix,
        string $charset
    ): array {
        if (!$schema instanceof AbstractTableSchema) {
            return [];
        }
        if ($currentVersion !== '') {
            return $schema->getUpgradeSql($currentVersion, $prefix, $charset);
        }

        return SchemaGuards::tableExists($schema->getTableName())
            ? $schema->getUnversionedTableSql($prefix, $charset)
            : [];
    }

    /**
     * Drop all registered tables. For manual reset / uninstall only.
     */
    public function dropAll(): void
    {
        /** @var \wpdb $wpdb */
        global $wpdb;

        foreach ($this->schemas as $schema) {
            $fullName = $wpdb->prefix . $schema->getTableName();
            $wpdb->query("DROP TABLE IF EXISTS `{$fullName}`");
            delete_option('minpin_table_version_' . $schema->getTableName());
        }
    }

    /**
     * Get all prefixed table names (for wpmu_drop_tables filter).
     *
     * @return string[]
     */
    public function getAllTableNames(?string $prefix = null): array
    {
        if ($prefix === null) {
            /** @var \wpdb $wpdb */
            global $wpdb;
            $prefix = $wpdb->prefix;
        }

        $names = [];
        foreach ($this->schemas as $schema) {
            $names[] = $prefix . $schema->getTableName();
        }

        return $names;
    }

    /**
     * @return TableSchemaInterface[]
     */
    public function getSchemas(): array
    {
        return $this->schemas;
    }
}
