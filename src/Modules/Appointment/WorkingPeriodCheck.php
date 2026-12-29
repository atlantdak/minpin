<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment;

use MinPin\Modules\Appointment\Schedule\BreakInterval;

/**
 * Result of AvailabilityCalculator::checkWorkingPeriod().
 */
final class WorkingPeriodCheck
{
    public function __construct(
        public readonly WorkingPeriodFit $fit,
        public readonly ?BreakInterval $break = null,   // set when fit is OverlapsBreak, or when Fits only because breaks were allowed
    ) {
    }

    public function fits(): bool
    {
        return $this->fit === WorkingPeriodFit::Fits;
    }

    public function overrodeBreak(): bool
    {
        return $this->fits() && $this->break !== null;
    }
}
