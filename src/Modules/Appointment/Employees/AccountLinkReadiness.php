<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Employees;

use Closure;

/**
 * Whether an employee↔account link may be trusted.
 *
 * Schema TRUSTED_LINKS_VERSION (2.2.3) of minpin_employees clears every link stored under an
 * earlier version, makes the column unique and verifies the table is InnoDB, whose row locks and
 * rollback the link write and every scoped write rely on. SchemaManager records it only after the
 * unique index, the engine and the clean-up are verified by probes that answered. Until then a
 * stored link grants nothing, and no new link is written.
 */
final class AccountLinkReadiness
{
    public const REQUIRED_VERSION = \MinPin\Modules\Appointment\Schema\EmployeesTableSchema::TRUSTED_LINKS_VERSION;
    public const OPTION = 'minpin_table_version_minpin_employees';

    /** @param (Closure(): string)|null $storedVersion defaults to the schema version option */
    public function __construct(private readonly ?Closure $storedVersion = null)
    {
    }

    /** Always ready — for wiring that has no schema to check. */
    public static function ready(): self
    {
        return new self(static fn (): string => self::REQUIRED_VERSION);
    }

    public function isReady(): bool
    {
        $version = $this->storedVersion !== null
            ? ($this->storedVersion)()
            : (function_exists('get_option') ? (string) get_option(self::OPTION, '') : '');

        return $version !== '' && version_compare($version, self::REQUIRED_VERSION, '>=');
    }
}
