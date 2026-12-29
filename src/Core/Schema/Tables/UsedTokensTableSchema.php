<?php

declare(strict_types=1);

namespace MinPin\Core\Schema\Tables;

use MinPin\Core\Schema\AbstractTableSchema;

class UsedTokensTableSchema extends AbstractTableSchema
{
    public function getTableName(): string
    {
        return 'minpin_used_tokens';
    }

    public function getVersion(): string
    {
        return '1.0.0';
    }

    public function getCreateSql(string $prefix, string $charset): string
    {
        return "CREATE TABLE {$prefix}minpin_used_tokens (
            token_hash char(64) NOT NULL,
            booking_uid varchar(64) NOT NULL,
            used_at int unsigned NOT NULL,
            expires_at int unsigned NOT NULL,
            PRIMARY KEY  (token_hash),
            KEY idx_booking (booking_uid),
            KEY idx_expires (expires_at)
        ) {$charset};";
    }
}
