<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Schema;

use MinPin\Core\Schema\AbstractTableSchema;

class ServiceEmployeesTableSchema extends AbstractTableSchema
{
    public function getTableName(): string
    {
        return 'minpin_service_employees';
    }

    public function getVersion(): string
    {
        return '1.0.0';
    }

    public function getCreateSql(string $prefix, string $charset): string
    {
        return "CREATE TABLE {$prefix}minpin_service_employees (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            service_id bigint(20) unsigned NOT NULL,
            employee_id bigint(20) unsigned NOT NULL,
            price_override decimal(10,2) DEFAULT NULL,
            duration_override int unsigned DEFAULT NULL,
            min_capacity_override int unsigned DEFAULT NULL,
            max_capacity_override int unsigned DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY service_employee (service_id, employee_id),
            KEY employee_id (employee_id)
        ) {$charset};";
    }
}
