<?php

declare(strict_types=1);

namespace MinPin\Core\Schema\Tables;

use MinPin\Core\Schema\AbstractTableSchema;

class CustomersTableSchema extends AbstractTableSchema
{
    public function getTableName(): string
    {
        return 'minpin_customers';
    }

    public function getVersion(): string
    {
        return '1.0.0';
    }

    public function getCreateSql(string $prefix, string $charset): string
    {
        return "CREATE TABLE {$prefix}minpin_customers (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            wp_user_id bigint(20) unsigned DEFAULT NULL,
            first_name varchar(100) NOT NULL DEFAULT '',
            last_name varchar(100) NOT NULL DEFAULT '',
            email varchar(255) DEFAULT NULL,
            phone varchar(50) NOT NULL DEFAULT '',
            phone_e164 varchar(32) DEFAULT NULL,
            identity_hash char(64) DEFAULT NULL,
            created_from_booking_id bigint(20) unsigned DEFAULT NULL,
            match_provenance longtext DEFAULT NULL,
            potential_duplicate_of bigint(20) unsigned DEFAULT NULL,
            is_erased tinyint(1) NOT NULL DEFAULT 0,
            notes text NOT NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY email (email),
            UNIQUE KEY phone_e164 (phone_e164),
            KEY wp_user_id (wp_user_id),
            KEY name_lookup (last_name, first_name),
            KEY identity_hash (identity_hash),
            KEY potential_duplicate_of (potential_duplicate_of),
            KEY idx_created_at (created_at)
        ) {$charset};";
    }
}
