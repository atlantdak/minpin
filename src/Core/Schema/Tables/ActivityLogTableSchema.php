<?php

declare(strict_types=1);

namespace MinPin\Core\Schema\Tables;

use MinPin\Core\Schema\AbstractTableSchema;

class ActivityLogTableSchema extends AbstractTableSchema
{
    public function getTableName(): string
    {
        return 'minpin_activity_log';
    }

    public function getVersion(): string
    {
        return '1.0.0';
    }

    public function getCreateSql(string $prefix, string $charset): string
    {
        return "CREATE TABLE {$prefix}minpin_activity_log (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            module_type varchar(50) NOT NULL DEFAULT 'core',
            entity_type varchar(50) NOT NULL,
            entity_id bigint(20) unsigned NOT NULL,
            action varchar(50) NOT NULL,
            description text NOT NULL,
            old_values longtext DEFAULT NULL,
            new_values longtext DEFAULT NULL,
            user_id bigint(20) unsigned DEFAULT NULL,
            user_name varchar(100) NOT NULL DEFAULT '',
            ip_address varchar(45) NOT NULL DEFAULT '',
            actor_type varchar(20) NOT NULL DEFAULT 'system',
            actor_id bigint(20) unsigned DEFAULT NULL,
            diff longtext DEFAULT NULL,
            ip varchar(45) NOT NULL DEFAULT '',
            user_agent varchar(255) NOT NULL DEFAULT '',
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY entity_lookup (entity_type, entity_id),
            KEY user_id (user_id),
            KEY module_type (module_type),
            KEY created_at (created_at),
            KEY actor (actor_type, actor_id),
            KEY actor_time (actor_type, created_at),
            KEY author_time (actor_type, user_id, created_at),
            KEY entity_time (entity_type, created_at),
            KEY action_time (action, created_at)
        ) ENGINE=InnoDB {$charset};";
    }
}
