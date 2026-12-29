<?php

declare(strict_types=1);

namespace MinPin\Core\Schema;

use MinPin\Core\Contracts\TableSchemaInterface;

abstract class AbstractTableSchema implements TableSchemaInterface
{
    abstract public function getTableName(): string;

    abstract public function getVersion(): string;

    abstract public function getCreateSql(string $prefix, string $charset): string;

    /**
     * Return SQL statements needed to upgrade from a previous version.
     *
     * @return string[]
     */
    public function getUpgradeSql(string $fromVersion, string $prefix, string $charset): array
    {
        return [];
    }

    /**
     * Statements for a table that already exists while no version of it is recorded (the version
     * option was lost, or the table was created outside this manager). The default trusts such a
     * table as it is; a schema whose upgrade clears untrusted data overrides it, so an unversioned
     * table is never certified without that step.
     *
     * @return string[]
     */
    public function getUnversionedTableSql(string $prefix, string $charset): array
    {
        return [];
    }

    /**
     * Post-condition checked after an upgrade, before the version is recorded. A schema whose
     * upgrade guarantees something security-relevant (a unique index, a cleared column)
     * overrides it, so a partly failed upgrade is retried instead of marked done.
     *
     * $fromVersion is the version recorded before this upgrade ('' when none was: a fresh
     * install, or a table of unknown provenance). A failed probe throws, which SchemaManager
     * treats as a failed upgrade.
     *
     * @throws \RuntimeException when an introspection probe fails
     */
    public function isUpgradeComplete(string $fromVersion = ''): bool
    {
        return true;
    }
}
