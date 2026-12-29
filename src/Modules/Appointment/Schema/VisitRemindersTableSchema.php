<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Schema;

use MinPin\Core\Schema\AbstractTableSchema;

/**
 * One row per email about the time of a visit ("kind"): a visit at one start time, or, for the one
 * after the visits, the booking in reservation_id (see VisitReminders). The unique key is what
 * keeps two cron runs from sending the same email; a moved visit has another start.
 */
final class VisitRemindersTableSchema extends AbstractTableSchema
{
    public function getTableName(): string
    {
        return 'minpin_visit_reminders';
    }

    public function getVersion(): string
    {
        return '1.0.0';
    }

    public function getCreateSql(string $prefix, string $charset): string
    {
        return "CREATE TABLE {$prefix}minpin_visit_reminders (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            kind varchar(40) NOT NULL DEFAULT 'customer_reminder',
            reservation_id bigint(20) unsigned NOT NULL,
            visit_start_gmt datetime NOT NULL,
            status varchar(20) NOT NULL,
            attempts smallint(5) unsigned NOT NULL DEFAULT 1,
            changed_gmt datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY visit_kind (reservation_id, visit_start_gmt, kind)
        ) ENGINE=InnoDB {$charset};";
    }
}
