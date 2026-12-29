<?php

declare(strict_types=1);

namespace MinPin\Core\Schema\Tables;

use MinPin\Core\Schema\AbstractTableSchema;

class EmployeeGatewayAccountsTableSchema extends AbstractTableSchema
{
    public function getTableName(): string
    {
        return 'minpin_employee_gateway_accounts';
    }

    public function getVersion(): string
    {
        return '1.0.0';
    }

    public function getCreateSql(string $prefix, string $charset): string
    {
        return "CREATE TABLE {$prefix}minpin_employee_gateway_accounts (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            employee_id bigint(20) unsigned NOT NULL,
            gateway varchar(50) NOT NULL,
            account_id varchar(255) NOT NULL,
            account_email varchar(255) DEFAULT NULL,
            is_active tinyint(1) NOT NULL DEFAULT 1,
            capabilities longtext DEFAULT NULL,
            connected_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY employee_gateway (employee_id, gateway),
            KEY gateway (gateway)
        ) {$charset};";
    }
}
