<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\BookingService;

use MinPin\Modules\Appointment\Schedule\BreakInterval;

/**
 * Result of SlotMatcher::check() for one reservation.
 */
final class SlotCheckResult
{
    public function __construct(
        public readonly bool $available,
        public readonly ?BreakInterval $break = null,  // unavailable because of this break, or available because it was allowed
        public readonly bool $isOutsideHours = false, // the employee does not work then, or not at that location
    ) {
    }

    public function blockedByBreak(): bool
    {
        return !$this->available && $this->break !== null;
    }

    public function overrodeBreak(): bool
    {
        return $this->available && $this->break !== null;
    }
}
