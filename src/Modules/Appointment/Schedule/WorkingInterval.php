<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Schedule;

/**
 * Working time of one employee's day at one location, in minutes from site-local midnight
 *.
 */
final class WorkingInterval
{
    public function __construct(
        public readonly int $startMin,
        public readonly int $endMin,          // exclusive
        public readonly ?int $locationId,
    ) {
    }
}
