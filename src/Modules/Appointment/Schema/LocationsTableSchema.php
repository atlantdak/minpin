<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Schema;

use MinPin\Core\Schema\AbstractTableSchema;

class LocationsTableSchema extends AbstractTableSchema
{
    public function getTableName(): string
    {
        return 'minpin_locations';
    }

    public function getVersion(): string
    {
        return '1.0.0';
    }

    public function getCreateSql(string $prefix, string $charset): string
    {
        return "CREATE TABLE {$prefix}minpin_locations (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            name varchar(200) NOT NULL,
            info text NOT NULL,
            color varchar(9) NOT NULL DEFAULT '#3858e9',
            status varchar(20) NOT NULL DEFAULT 'published',
            timezone varchar(50) DEFAULT NULL,
            address text DEFAULT NULL,
            city varchar(100) DEFAULT NULL,
            country varchar(2) DEFAULT NULL,
            postcode varchar(20) DEFAULT NULL,
            phone varchar(50) DEFAULT NULL,
            email varchar(255) DEFAULT NULL,
            lat decimal(10,7) DEFAULT NULL,
            lng decimal(10,7) DEFAULT NULL,
            is_active tinyint(1) NOT NULL DEFAULT 1,
            sort_order int NOT NULL DEFAULT 0,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY is_active (is_active, sort_order),
            KEY status (status),
            KEY country (country),
            KEY city (city)
        ) {$charset};";
    }
}
