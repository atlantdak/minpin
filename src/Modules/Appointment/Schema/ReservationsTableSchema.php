<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Schema;

use MinPin\Core\Schema\AbstractTableSchema;

class ReservationsTableSchema extends AbstractTableSchema
{
    public function getTableName(): string
    {
        return 'minpin_reservations';
    }

    public function getVersion(): string
    {
        return '1.0.0';
    }

    public function getCreateSql(string $prefix, string $charset): string
    {
        return "CREATE TABLE {$prefix}minpin_reservations (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            uid varchar(36) NOT NULL,
            booking_id bigint(20) unsigned NOT NULL,
            service_id bigint(20) unsigned NOT NULL,
            employee_id bigint(20) unsigned NOT NULL,
            location_id bigint(20) unsigned DEFAULT NULL,
            timezone varchar(50) NOT NULL,
            timezone_source varchar(20) NOT NULL DEFAULT 'service',
            start_utc datetime NOT NULL,
            start_local datetime NOT NULL,
            end_utc datetime NOT NULL,
            end_local datetime NOT NULL,
            buffer_start_utc datetime NOT NULL,
            buffer_start_local datetime NOT NULL,
            buffer_end_utc datetime NOT NULL,
            buffer_end_local datetime NOT NULL,
            start_gmt datetime NULL DEFAULT NULL,
            end_gmt datetime NULL DEFAULT NULL,
            bdate date GENERATED ALWAYS AS (DATE(start_gmt)) STORED,
            capacity int unsigned NOT NULL DEFAULT 1,
            price decimal(10,2) NOT NULL DEFAULT 0.00,
            discount decimal(10,2) NOT NULL DEFAULT 0.00,
            total_price decimal(10,2) NOT NULL DEFAULT 0.00,
            deposit_amount decimal(10,2) NOT NULL DEFAULT 0.00,
            sent_notification_ids longtext DEFAULT NULL,
            start_set_gmt datetime NULL DEFAULT NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY uid (uid),
            KEY booking_id (booking_id),
            KEY availability (employee_id, start_utc, end_utc),
            KEY service_id (service_id),
            KEY idx_employee_start_gmt (employee_id, start_gmt),
            KEY idx_service_start_gmt (service_id, start_gmt),
            KEY idx_location_start_gmt (location_id, start_gmt),
            KEY idx_booking_bdate (booking_id, bdate),
            KEY idx_start_end_gmt (start_gmt, end_gmt),
            KEY idx_employee_end_start (employee_id, end_utc, start_utc),
            KEY idx_employee_booking (employee_id, booking_id),
            KEY idx_location_booking (location_id, booking_id)
        ) ENGINE=InnoDB {$charset};";
    }
}
