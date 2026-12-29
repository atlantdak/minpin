<?php

declare(strict_types=1);

namespace MinPin\Core\Schema\Tables;

use MinPin\Core\Schema\AbstractTableSchema;

class RateLimitsTableSchema extends AbstractTableSchema
{
    public function getTableName(): string
    {
        return 'minpin_rate_limits';
    }

    public function getVersion(): string
    {
        return '1.0.0';
    }

    public function getCreateSql(string $prefix, string $charset): string
    {
        return "CREATE TABLE {$prefix}minpin_rate_limits (
            bucket_key varbinary(64) NOT NULL,
            count int unsigned NOT NULL DEFAULT 0,
            expires_at int unsigned NOT NULL,
            PRIMARY KEY  (bucket_key),
            KEY idx_expires (expires_at)
        ) {$charset};";
    }
}
