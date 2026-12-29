<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\BookingService;

/**
 * The booking changed between the pre-lock read and the employee locks: as it is now, the
 * write needs an employee lock the current attempt does not hold.
 *
 * Thrown from inside the write transaction before anything is written, so the runner's
 * rollback loses nothing. BookingWritePipeline::runTransaction() retries with the union of
 * held and needed ids, at most BookingWritePipeline::LOCK_PLAN_ATTEMPTS attempts in total.
 */
final class EmployeeLockPlanChangedException extends \RuntimeException
{
    /**
     * @param int[] $neededIds employee ids the fresh booking needs locked, unique and ascending
     */
    public function __construct(public readonly array $neededIds)
    {
        parent::__construct(sprintf(
            'The booking changed before its employee locks were taken; employees needed: %s.',
            implode(', ', $neededIds),
        ));
    }
}
