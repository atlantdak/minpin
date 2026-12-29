<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Schema;

use MinPin\Core\Schema\AbstractTableSchema;
use MinPin\Core\Schema\SchemaGuards;

class EmployeesTableSchema extends AbstractTableSchema
{
    /**
     * First version whose account links are trusted: written only by the validated, audited
     * link route, on a table verified to be InnoDB, whose row locks and rollback the link write
     * and every scoped write rely on. AccountLinkReadiness requires it.
     */
    public const TRUSTED_LINKS_VERSION = '1.0.0';

    public function getTableName(): string
    {
        return 'minpin_employees';
    }

    public function getVersion(): string
    {
        return self::TRUSTED_LINKS_VERSION;
    }

    public function getCreateSql(string $prefix, string $charset): string
    {
        return "CREATE TABLE {$prefix}minpin_employees (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            wp_user_id bigint(20) unsigned DEFAULT NULL,
            name varchar(200) NOT NULL,
            email varchar(255) DEFAULT NULL,
            phone varchar(50) NOT NULL DEFAULT '',
            bio text NOT NULL,
            contacts longtext DEFAULT NULL,
            social_networks longtext DEFAULT NULL,
            additional_info longtext DEFAULT NULL,
            color varchar(9) NOT NULL DEFAULT '#3858e9',
            status varchar(20) NOT NULL DEFAULT 'published',
            timezone varchar(50) DEFAULT NULL,
            avatar_url varchar(500) DEFAULT NULL,
            default_location_id bigint(20) unsigned DEFAULT NULL,
            is_active tinyint(1) NOT NULL DEFAULT 1,
            sort_order int NOT NULL DEFAULT 0,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY wp_user_id (wp_user_id),
            KEY default_location_id (default_location_id),
            KEY is_active (is_active, sort_order),
            KEY status (status)
        ) ENGINE=InnoDB {$charset};";
    }

    /**
     * A table found with no recorded version has unknown provenance: a link is a grant of access,
     * so every link is cleared before the version, and with it link trust, is recorded.
     *
     * @return string[]
     */
    public function getUnversionedTableSql(string $prefix, string $charset): array
    {
        $table      = $prefix . 'minpin_employees';
        $statements = [];
        // dbDelta never changes the engine of an existing table.
        if (!SchemaGuards::tableIsInnoDb('minpin_employees')) {
            $statements[] = "ALTER TABLE {$table} ENGINE=InnoDB";
        }
        // Before the UNIQUE index is built.
        $statements[] = "UPDATE {$table} SET wp_user_id = NULL WHERE wp_user_id IS NOT NULL";
        if (!SchemaGuards::indexIsUnique('minpin_employees', 'wp_user_id')) {
            $statements[] = SchemaGuards::indexExists('minpin_employees', 'wp_user_id')
                ? "ALTER TABLE {$table} DROP INDEX wp_user_id, ADD UNIQUE KEY wp_user_id (wp_user_id)"
                : "ALTER TABLE {$table} ADD UNIQUE KEY wp_user_id (wp_user_id)";
        }

        return $statements;
    }

    /**
     * The account link is trusted only once wp_user_id is verified unique, the table is verified
     * InnoDB, and, when no version was recorded, no link is left: the clean-up itself is verified,
     * not assumed from the statements that ran. A failed probe throws.
     *
     * @throws \RuntimeException when an introspection probe fails
     */
    public function isUpgradeComplete(string $fromVersion = ''): bool
    {
        return SchemaGuards::indexIsUnique('minpin_employees', 'wp_user_id')
            && SchemaGuards::tableIsInnoDb('minpin_employees')
            && ($fromVersion !== '' || !SchemaGuards::hasRowsWhere('minpin_employees', 'wp_user_id IS NOT NULL'));
    }
}
