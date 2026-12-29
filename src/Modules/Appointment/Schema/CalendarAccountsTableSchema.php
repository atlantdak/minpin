<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Schema;

use MinPin\Core\Schema\AbstractTableSchema;

/** Google accounts: one for an employee, and employee_id 0 for the calendar of the whole site. */
final class CalendarAccountsTableSchema extends AbstractTableSchema
{
    public function getTableName(): string
    {
        return 'minpin_calendar_accounts';
    }

    public function getVersion(): string
    {
        return '1.0.0';
    }

    public function getCreateSql(string $prefix, string $charset): string
    {
        // access: the refresh token and whom it belongs to; token: the current access token. Both encrypted.
        return "CREATE TABLE {$prefix}minpin_calendar_accounts (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            employee_id bigint(20) unsigned NOT NULL,
            access text NOT NULL,
            token text NOT NULL,
            calendar_id varchar(255) NOT NULL DEFAULT '',
            read_busy tinyint(1) NOT NULL DEFAULT 0,
            problem varchar(40) NOT NULL DEFAULT '',
            next_try_gmt datetime DEFAULT NULL,
            checked_gmt datetime DEFAULT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY employee (employee_id)
        ) ENGINE=InnoDB {$charset};";
    }
}
