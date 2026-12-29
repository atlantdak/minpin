<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Schema;

use MinPin\Core\Schema\AbstractTableSchema;

/**
 * Events MinPin keeps in Google calendars. One row is one time of one employee in one calendar, so
 * the visits of a group class share an event.
 */
final class CalendarEventsTableSchema extends AbstractTableSchema
{
    public function getTableName(): string
    {
        return 'minpin_calendar_events';
    }

    public function getVersion(): string
    {
        return '1.0.0';
    }

    public function getCreateSql(string $prefix, string $charset): string
    {
        // sent and tried: hashes of the event as Google has it, and as it was last tried. calendar_id is
        // written before the first request: without it Google has never heard of the event.
        return "CREATE TABLE {$prefix}minpin_calendar_events (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            account_id bigint(20) unsigned NOT NULL,
            employee_id bigint(20) unsigned NOT NULL,
            service_id bigint(20) unsigned NOT NULL,
            location_id bigint(20) unsigned NOT NULL DEFAULT 0,
            start_utc datetime NOT NULL,
            end_utc datetime NOT NULL,
            calendar_id varchar(255) NOT NULL DEFAULT '',
            event_id varchar(64) NOT NULL,
            sent varchar(32) NOT NULL DEFAULT '',
            tried varchar(32) NOT NULL DEFAULT '',
            status varchar(10) NOT NULL DEFAULT 'waiting',
            error varchar(40) NOT NULL DEFAULT '',
            attempts int unsigned NOT NULL DEFAULT 0,
            next_try_gmt datetime DEFAULT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY slot (account_id, employee_id, start_utc, end_utc, service_id, location_id),
            KEY ends (account_id, end_utc),
            KEY visit (employee_id, start_utc)
        ) ENGINE=InnoDB {$charset};";
    }
}
