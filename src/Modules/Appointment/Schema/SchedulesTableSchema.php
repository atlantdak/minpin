<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Schema;

use MinPin\Core\Schema\AbstractTableSchema;
use MinPin\Core\Schema\SchemaGuards;

class SchedulesTableSchema extends AbstractTableSchema
{
    /**
     * First version verified to be InnoDB: the scoped schedule write
     * and the booking scope's location rule rely on its row locks and rollback.
     * ScheduleLockReadiness requires it.
     */
    public const TRANSACTIONAL_VERSION = '1.0.0';

    public function getTableName(): string
    {
        return 'minpin_schedules';
    }

    public function getVersion(): string
    {
        return self::TRANSACTIONAL_VERSION;
    }

    public function getCreateSql(string $prefix, string $charset): string
    {
        return "CREATE TABLE {$prefix}minpin_schedules (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            employee_id bigint(20) unsigned NOT NULL,
            location_id bigint(20) unsigned DEFAULT NULL,
            day_of_week tinyint unsigned DEFAULT NULL,
            start_date date DEFAULT NULL,
            end_date date DEFAULT NULL,
            start_time time DEFAULT NULL,
            end_time time DEFAULT NULL,
            type varchar(20) NOT NULL DEFAULT 'work',
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY weekly (employee_id, day_of_week),
            KEY dated (employee_id, start_date, end_date)
        ) ENGINE=InnoDB {$charset};";
    }

    /** @return string[] dbDelta never changes the engine of an existing table */
    public function getUnversionedTableSql(string $prefix, string $charset): array
    {
        return SchemaGuards::tableIsInnoDb('minpin_schedules') ? [] : ["ALTER TABLE {$prefix}minpin_schedules ENGINE=InnoDB"];
    }

    /** @throws \RuntimeException when an introspection probe fails */
    public function isUpgradeComplete(string $fromVersion = ''): bool
    {
        return SchemaGuards::tableIsInnoDb('minpin_schedules');
    }
}
