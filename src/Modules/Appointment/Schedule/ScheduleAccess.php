<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Schedule;

use MinPin\Core\DateTime\SiteClock;
use MinPin\Modules\Appointment\Repositories\ScheduleRepository;
use MinPin\Modules\Appointment\Scope\BookingScope;
use MinPin\Modules\Appointment\Scope\BookingScopeSource;
use MinPin\WordPress\Rest\ErrorFactory;
use WP_Error;

/**
 * Whose schedule the viewer may open and change (capability spec D3): an unrestricted viewer
 * everyone's, a scoped one their linked employee's. A scope with locations (a branch manager) also
 * opens the schedules of the published employees who work there; everyone else's is 404. Without a
 * scope source nothing is allowed.
 */
final class ScheduleAccess
{
    /** @var \Closure(): int */
    private readonly \Closure $currentUserId;

    /** @param (\Closure(): int)|null $currentUserId defaults to get_current_user_id() */
    public function __construct(
        private readonly ScheduleRepository $repo,
        private readonly ?BookingScopeSource $source,
        private readonly SiteClock $clock,
        ?\Closure $currentUserId = null,
    ) {
        $this->currentUserId = $currentUserId
            ?? static fn (): int => function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
    }

    public function scope(): BookingScope
    {
        return $this->source?->current() ?? BookingScope::denyAll();
    }

    /** The scope read on rows locked for a write. */
    public function lockedScope(): BookingScope
    {
        return $this->source?->currentLocked() ?? BookingScope::denyAll();
    }

    /** May the viewer see this schedule at all? */
    public function check(mixed $employeeId): bool|WP_Error
    {
        if ($this->owns($employeeId)) {
            return true;
        }
        $scope = $this->scope();
        if ($scope->locationIds() === [] || !is_numeric($employeeId) || (int) $employeeId <= 0) {
            return $this->outOfScope();
        }

        return $this->worksAt($scope, (int) $employeeId) ? true : $this->employeeNotFound();
    }

    /** The schedule is the viewer's in full: theirs, or anyone's for an unrestricted viewer. */
    public function owns(mixed $employeeId): bool
    {
        $scope = $this->scope();
        if ($scope->isUnrestricted()) {
            return true;
        }
        $linked = $scope->linkedEmployeeId();

        return $linked !== null && is_numeric($employeeId) && (int) $employeeId === $linked;
    }

    public function worksAt(BookingScope $scope, int $employeeId): bool
    {
        return $this->repo->getEmployeeIdsAtLocations($scope->locationIds(), $this->clock->today(), $employeeId) !== [];
    }

    /** The viewer's narrowed look at this schedule; null when it is theirs in full. */
    public function branchView(int $employeeId): ?BranchSchedule
    {
        return $this->owns($employeeId) ? null : BranchSchedule::of($this->scope());
    }

    /**
     * The location scope rule (minpin_read_location_bookings) reads its locations from this
     * schedule, so a scoped editor may keep or drop their locations but never add one — only
     * an unrestricted user assigns an employee to a new location (review P1).
     *
     * Returned as a guard the repository runs on the locations it read under the write's own row
     * lock: a check made before the transaction could approve a location an unrestricted manager
     * removed in between, and the write would restore it.
     *
     * The same guard re-checks the account link on the employee row read under that lock:
     * the permission callback resolved the link before the transaction, so
     * an administrator who unlinks, reassigns or trashes the record in between must win. The row
     * must still belong to the current user and not be trashed, else the write is out of scope.
     *
     * @param list<array<string, mixed>> $entries
     * @return (\Closure(list<int>, ?array<string, mixed>): ?WP_Error)|null
     */
    public function guard(array $entries): ?\Closure
    {
        if ($this->scope()->isUnrestricted()) {
            return null;
        }
        $userId     = ($this->currentUserId)();
        $outOfScope = $this->outOfScope();

        return static function (array $current, ?array $employee = null) use ($entries, $userId, $outOfScope): ?WP_Error {
            if (
                $employee === null
                || $userId <= 0
                || !isset($employee['wp_user_id'])
                || (int) $employee['wp_user_id'] !== $userId
                || ($employee['status'] ?? null) === 'trashed'
            ) {
                return $outOfScope;
            }

            $current = array_map('intval', $current);
            foreach ($entries as $index => $entry) {
                $loc = $entry['location_id'] ?? null;
                if ($loc !== null && !in_array((int) $loc, $current, true)) {
                    return ErrorFactory::custom(
                        'minpin_schedule_location_out_of_scope',
                        __('You cannot add a location to your schedule.', 'minpin'),
                        403,
                        ['index' => $index, 'field' => 'location_id'],
                    );
                }
            }

            return null;
        };
    }

    public function employeeNotFound(): WP_Error
    {
        return ErrorFactory::custom('minpin_employee_not_found', __('Employee not found.', 'minpin'), 404);
    }

    public function outOfScope(): WP_Error
    {
        return ErrorFactory::custom(
            'minpin_schedule_out_of_scope',
            __('You can manage only your own schedule.', 'minpin'),
            403,
        );
    }

    /** A limited account writes only under row locks and rollback. */
    public static function lockUnavailable(): WP_Error
    {
        return ErrorFactory::custom(
            'minpin_schedule_scope_unavailable',
            __('Schedules cannot be edited from a limited account until the database upgrade completes.', 'minpin'),
            503,
        );
    }

    public static function notSaved(): WP_Error
    {
        return ErrorFactory::custom('minpin_schedule_not_saved', __('The schedule was not saved.', 'minpin'), 500);
    }
}
