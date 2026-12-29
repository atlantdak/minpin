<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Schema;

use MinPin\Core\Schema\AbstractTableSchema;

/** Which record here came from which record of another booking plugin. local_id 0: looked at and left out. */
class ImportedRecordsTableSchema extends AbstractTableSchema
{
    public function getTableName(): string
    {
        return 'minpin_imported_records';
    }

    public function getVersion(): string
    {
        return '1.0.0';
    }

    public function getCreateSql(string $prefix, string $charset): string
    {
        return "CREATE TABLE {$prefix}minpin_imported_records (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            source varchar(20) NOT NULL,
            kind varchar(20) NOT NULL,
            source_id bigint(20) unsigned NOT NULL,
            local_id bigint(20) unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY  (id),
            UNIQUE KEY source_record (source, kind, source_id)
        ) ENGINE=InnoDB {$charset};";
    }
}
