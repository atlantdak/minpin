<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Schema;

use MinPin\Core\Schema\AbstractTableSchema;

/** When an employee is busy in Google, as last read: times alone, a row for each month. */
final class CalendarBusyTableSchema extends AbstractTableSchema
{
    public function getTableName(): string
    {
        return 'minpin_calendar_busy';
    }

    public function getVersion(): string
    {
        return '1.0.0';
    }

    public function getCreateSql(string $prefix, string $charset): string
    {
        return "CREATE TABLE {$prefix}minpin_calendar_busy (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            account_id bigint(20) unsigned NOT NULL,
            month char(7) NOT NULL,
            periods longtext NOT NULL,
            read_gmt datetime DEFAULT NULL,
            tried_gmt datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY month (account_id, month)
        ) ENGINE=InnoDB {$charset};";
    }
}
