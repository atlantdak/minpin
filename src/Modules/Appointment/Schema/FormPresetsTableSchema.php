<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Schema;

use MinPin\Core\Schema\AbstractTableSchema;

class FormPresetsTableSchema extends AbstractTableSchema
{
    public function getTableName(): string
    {
        return 'minpin_form_presets';
    }

    public function getVersion(): string
    {
        return '1.0.0';
    }

    public function getCreateSql(string $prefix, string $charset): string
    {
        return "CREATE TABLE {$prefix}minpin_form_presets (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            slug varchar(64) NOT NULL,
            title varchar(255) NOT NULL,
            config longtext NOT NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY slug (slug)
        ) {$charset};";
    }
}
