<?php

declare(strict_types=1);

namespace MinPin\Core\Schema\Tables;

use MinPin\Core\Schema\AbstractTableSchema;

class IdempotencyKeysTableSchema extends AbstractTableSchema
{
    public function getTableName(): string
    {
        return 'minpin_idempotency_keys';
    }

    public function getVersion(): string
    {
        return '1.0.0';
    }

    public function getCreateSql(string $prefix, string $charset): string
    {
        return "CREATE TABLE {$prefix}minpin_idempotency_keys (
            idempotency_key varchar(64) NOT NULL,
            request_hash char(64) NOT NULL,
            response_status int unsigned NOT NULL,
            response_body mediumtext NOT NULL,
            expires_at int unsigned NOT NULL,
            PRIMARY KEY  (idempotency_key),
            KEY idx_expires (expires_at)
        ) {$charset};";
    }
}
