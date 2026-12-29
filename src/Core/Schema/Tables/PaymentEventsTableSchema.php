<?php

declare(strict_types=1);

namespace MinPin\Core\Schema\Tables;

use MinPin\Core\Schema\AbstractTableSchema;

class PaymentEventsTableSchema extends AbstractTableSchema
{
    public function getTableName(): string
    {
        return 'minpin_payment_events';
    }

    /**
     * 1.1.0 — Added `kind` VARCHAR(40) column (B4) + UNIQUE KEY on gateway_event_id (B3).
     */
    public function getVersion(): string
    {
        return '1.0.0';
    }

    public function getCreateSql(string $prefix, string $charset): string
    {
        return "CREATE TABLE {$prefix}minpin_payment_events (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            payment_id bigint(20) unsigned NOT NULL,
            event_type varchar(50) NOT NULL,
            kind varchar(40) NOT NULL DEFAULT '',
            status_from varchar(30) DEFAULT NULL,
            status_to varchar(30) DEFAULT NULL,
            amount decimal(10,2) DEFAULT NULL,
            gateway_event_id varchar(255) DEFAULT NULL,
            metadata longtext DEFAULT NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY payment_id (payment_id),
            KEY event_type (event_type),
            UNIQUE KEY uniq_gateway_event_id (gateway_event_id)
        ) {$charset};";
    }
}
