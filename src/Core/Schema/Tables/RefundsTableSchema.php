<?php

declare(strict_types=1);

namespace MinPin\Core\Schema\Tables;

use MinPin\Core\Schema\AbstractTableSchema;

class RefundsTableSchema extends AbstractTableSchema
{
    public function getTableName(): string
    {
        return 'minpin_refunds';
    }

    public function getVersion(): string
    {
        return '1.0.0';
    }

    public function getCreateSql(string $prefix, string $charset): string
    {
        return "CREATE TABLE {$prefix}minpin_refunds (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            payment_id bigint(20) unsigned NOT NULL,
            booking_id bigint(20) unsigned NOT NULL,
            amount decimal(12,2) NOT NULL,
            currency varchar(3) NOT NULL DEFAULT 'USD',
            reason text,
            gateway_refund_id varchar(191) DEFAULT NULL,
            status varchar(20) NOT NULL DEFAULT 'pending',
            created_by bigint(20) unsigned DEFAULT NULL,
            metadata longtext DEFAULT NULL,
            date_created_gmt datetime NOT NULL,
            date_completed_gmt datetime DEFAULT NULL,
            PRIMARY KEY (id),
            KEY payment_status (payment_id, status),
            KEY booking_id (booking_id),
            KEY date_created_gmt (date_created_gmt),
            KEY gateway_refund_id (gateway_refund_id)
        ) ENGINE=InnoDB {$charset};";
    }
}
