<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Schema;

use MinPin\Core\Schema\AbstractTableSchema;

class ServicesTableSchema extends AbstractTableSchema
{
    public function getTableName(): string
    {
        return 'minpin_services';
    }

    public function getVersion(): string
    {
        return '1.0.0';
    }

    public function getCreateSql(string $prefix, string $charset): string
    {
        return "CREATE TABLE {$prefix}minpin_services (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            title varchar(200) NOT NULL,
            description text NOT NULL,
            image_url varchar(500) DEFAULT NULL,
            type varchar(20) NOT NULL DEFAULT 'on_premise',
            status varchar(20) NOT NULL DEFAULT 'published',
            default_timezone varchar(50) DEFAULT NULL,
            price decimal(10,2) NOT NULL DEFAULT 0.00,
            cost_basis decimal(10,2) DEFAULT NULL,
            default_employee_id bigint(20) unsigned DEFAULT NULL,
            default_location_id bigint(20) unsigned DEFAULT NULL,
            category_id bigint(20) unsigned DEFAULT NULL,
            duration int unsigned NOT NULL DEFAULT 60,
            buffer_time_before int unsigned NOT NULL DEFAULT 0,
            buffer_time_after int unsigned NOT NULL DEFAULT 0,
            min_capacity int unsigned NOT NULL DEFAULT 1,
            max_capacity int unsigned NOT NULL DEFAULT 1,
            multiply_price tinyint(1) NOT NULL DEFAULT 1,
            color varchar(7) NOT NULL DEFAULT '',
            deposit_type varchar(20) NOT NULL DEFAULT 'disabled',
            deposit_amount decimal(10,2) NOT NULL DEFAULT 0.00,
            custom_time_step int unsigned NOT NULL DEFAULT 0,
            time_before_booking int unsigned DEFAULT NULL,
            max_advance_booking int unsigned DEFAULT NULL,
            is_group_service tinyint(1) NOT NULL DEFAULT 0,
            quantity_label varchar(100) NOT NULL DEFAULT '',
            notification_notice_1 text NOT NULL,
            notification_notice_2 text NOT NULL,
            sort_order int NOT NULL DEFAULT 0,
            is_active tinyint(1) NOT NULL DEFAULT 1,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY is_active (is_active, sort_order),
            KEY status (status),
            KEY default_employee_id (default_employee_id),
            KEY default_location_id (default_location_id),
            KEY category_id (category_id)
        ) {$charset};";
    }
}
