<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\BookingService;

/**
 * A named employee lock was not acquired within EmployeeBookingLock::TIMEOUT_SECONDS.
 * Callers map it to ErrorFactory::slotBusy() (409, Retry-After 2).
 */
final class EmployeeLockTimeoutException extends \RuntimeException
{
    public function __construct(public readonly int $employeeId)
    {
        parent::__construct(sprintf(
            'Could not acquire the booking lock for employee %d within %d seconds.',
            $employeeId,
            EmployeeBookingLock::TIMEOUT_SECONDS,
        ));
    }
}
