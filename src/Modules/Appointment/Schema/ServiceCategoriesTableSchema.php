<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Schema;

use MinPin\Core\Schema\AbstractTableSchema;

/** Flat list of service categories; a service points at one through minpin_services.category_id. */
class ServiceCategoriesTableSchema extends AbstractTableSchema
{
    public function getTableName(): string
    {
        return 'minpin_service_categories';
    }

    public function getVersion(): string
    {
        return '1.0.0';
    }

    public function getCreateSql(string $prefix, string $charset): string
    {
        return "CREATE TABLE {$prefix}minpin_service_categories (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            name varchar(200) NOT NULL,
            sort_order int NOT NULL DEFAULT 0,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY sort_order (sort_order)
        ) {$charset};";
    }
}
