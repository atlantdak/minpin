<?php
declare(strict_types=1);
namespace MinPin\Core\Contracts;

interface TableSchemaInterface
{
    public function getTableName(): string;
    public function getVersion(): string;
    public function getCreateSql(string $prefix, string $charset): string;
}
