<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Employees;

use MinPin\Modules\Appointment\Schema\SchedulesTableSchema;
use Closure;

/**
 * Whether the schedules table may back a scope guarantee.
 *
 * The booking scope's location rule and the scoped schedule write rely on row locks held to
 * COMMIT and on rollback. Schema 1.1.0 of minpin_schedules is recorded only once the table is
 * verified InnoDB; before that the location rule grants nothing and a scoped schedule write is
 * refused.
 */
final class ScheduleLockReadiness
{
    public const REQUIRED_VERSION = SchedulesTableSchema::TRANSACTIONAL_VERSION;
    public const OPTION = 'minpin_table_version_minpin_schedules';

    /** @param (Closure(): string)|null $storedVersion defaults to the schema version option */
    public function __construct(private readonly ?Closure $storedVersion = null)
    {
    }

    /** Always ready — for tests and wiring that has no schema to check. */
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
