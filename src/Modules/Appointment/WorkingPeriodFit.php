<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment;

/**
 * Outcome of the admin working-period check.
 */
enum WorkingPeriodFit: string
{
    case Fits = 'fits';
    case OutsideWorkingHours = 'outside_working_hours';
    case NoCapacity = 'no_capacity';
    case OverlapsBreak = 'overlaps_break';
}
