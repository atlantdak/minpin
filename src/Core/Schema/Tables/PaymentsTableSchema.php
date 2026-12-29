<?php

declare(strict_types=1);

namespace MinPin\Core\Schema\Tables;

use MinPin\Core\Schema\AbstractTableSchema;

class PaymentsTableSchema extends AbstractTableSchema
{
    public function getTableName(): string
    {
        return 'minpin_payments';
    }

    public function getVersion(): string
    {
        return '1.0.0';
    }

    public function getCreateSql(string $prefix, string $charset): string
    {
        return "CREATE TABLE {$prefix}minpin_payments (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            module_type varchar(50) NOT NULL,
            module_booking_id bigint(20) unsigned NOT NULL,
            gateway varchar(50) NOT NULL,
            gateway_payment_id varchar(255) DEFAULT NULL,
            gateway_mode varchar(10) NOT NULL DEFAULT 'live',
            amount decimal(12,2) NOT NULL DEFAULT 0.00,
            currency varchar(3) NOT NULL DEFAULT 'USD',
            status varchar(30) NOT NULL DEFAULT 'pending',
            payment_type varchar(20) NOT NULL DEFAULT 'full',
            employee_id bigint(20) unsigned DEFAULT NULL,
            customer_id bigint(20) unsigned DEFAULT NULL,
            description text NOT NULL,
            metadata longtext DEFAULT NULL,
            paid_at datetime DEFAULT NULL,
            refunded_at datetime DEFAULT NULL,
            date_created_gmt datetime NULL DEFAULT NULL,
            date_processed_gmt datetime DEFAULT NULL,
            list_date_gmt datetime GENERATED ALWAYS AS (COALESCE(date_processed_gmt, date_created_gmt)) STORED,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY module_booking (module_type, module_booking_id),
            KEY gateway_payment (gateway, gateway_payment_id),
            KEY status (status),
            KEY employee_id (employee_id),
            KEY customer_id (customer_id),
            KEY idx_module_booking_status (module_type, module_booking_id, status),
            KEY idx_list_date (list_date_gmt),
            KEY idx_amount (amount)
        ) ENGINE=InnoDB {$charset};";
    }
}
