<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Schedule;

use MinPin\Modules\Appointment\Enums\ScheduleType;

/**
 * A break or lunch row of one employee's day, in minutes from site-local midnight.
 */
final class BreakInterval
{
    public function __construct(
        public readonly ScheduleType $type,   // ScheduleType::Break or ScheduleType::Lunch
        public readonly int $startMin,        // minutes from site-local midnight
        public readonly int $endMin,          // exclusive
        public readonly ?int $locationId,     // null = applies to every location of the employee
    ) {
    }

    /** "HH:MM" local wall clock, used in error payloads. */
    public function startLabel(): string
    {
        return self::label($this->startMin);
    }

    public function endLabel(): string
    {
        return self::label($this->endMin);
    }

    private static function label(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }
}
