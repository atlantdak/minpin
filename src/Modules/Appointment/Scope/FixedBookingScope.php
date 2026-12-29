<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Scope;

/** A scope source that always answers with the scope it was given (tests, CLI, system jobs). */
final class FixedBookingScope implements BookingScopeSource
{
    public function __construct(private readonly BookingScope $scope)
    {
    }

    public function current(): BookingScope
    {
        return $this->scope;
    }

    /** A fixed scope is not derived from rows, so there is nothing to lock. */
    public function currentLocked(): BookingScope
    {
        return $this->scope;
    }
}
