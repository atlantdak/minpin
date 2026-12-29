<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Scope;

use MinPin\Modules\Appointment\Employees\AccountLinkReadiness;
use MinPin\Modules\Appointment\Employees\ScheduleLockReadiness;
use MinPin\Modules\Appointment\Repositories\EmployeeRepository;
use MinPin\Modules\Appointment\Repositories\ScheduleRepository;
use MinPin\WordPress\Rest\CapChecker;
use Closure;

/**
 * The booking scope of the current WordPress user (capability spec D2, D5, D6).
 *
 * Lazy: resolved on first use during dispatch, not when controllers are built at
 * rest_api_init — REST cookie authentication may still reset the user to 0 after that.
 * Memoized per user id, so one request resolves once.
 *
 * - multisite super admin → unrestricted (they pass every has_cap, scope caps included);
 * - holds minpin_read_own_bookings or minpin_read_location_bookings → scoped to the linked
 *   employee; unlinked, trashed or ambiguous link, or employees schema not yet at 2.2.2
 *   → deny all (the fail-closed case); the location rule grants nothing until the schedules
 *   table is verified InnoDB (ScheduleLockReadiness);
 * - holds neither, but minpin_read_bookings AND minpin_read_all_bookings → unrestricted
 *   (administrator, manager). Unrestricted is an explicit grant (decision 1);
 * - anyone else — minpin_read_bookings alone, anonymous — → deny all.
 */
final class CurrentUserBookingScope implements BookingScopeSource
{
    private const READ_CAP = 'minpin_read_bookings';
    private const READ_ALL_CAP = 'minpin_read_all_bookings';

    /** @var Closure(): int */
    private readonly Closure $currentUserId;
    /** @var Closure(): bool */
    private readonly Closure $isSuperAdmin;
    private readonly AccountLinkReadiness $linkReadiness;
    private readonly ScheduleLockReadiness $scheduleReadiness;
    private ?int $resolvedFor = null;
    private ?BookingScope $resolved = null;

    /**
     * @param (Closure(): int)|null  $currentUserId defaults to get_current_user_id()
     * @param (Closure(): bool)|null $isSuperAdmin  defaults to is_multisite() && is_super_admin()
     * @param AccountLinkReadiness|null $linkReadiness defaults to the employees schema version
     * @param ScheduleLockReadiness|null $scheduleReadiness defaults to the schedules schema version
     */
    public function __construct(
        private readonly CapChecker $capChecker,
        private readonly EmployeeRepository $employees,
        private readonly ScheduleRepository $schedules,
        ?Closure $currentUserId = null,
        ?Closure $isSuperAdmin = null,
        ?AccountLinkReadiness $linkReadiness = null,
        ?ScheduleLockReadiness $scheduleReadiness = null,
    ) {
        $this->linkReadiness = $linkReadiness ?? new AccountLinkReadiness();
        $this->scheduleReadiness = $scheduleReadiness ?? new ScheduleLockReadiness();
        $this->currentUserId = $currentUserId
            ?? static fn (): int => function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
        $this->isSuperAdmin = $isSuperAdmin
            ?? static fn (): bool => function_exists('is_multisite') && is_multisite()
                && function_exists('is_super_admin') && is_super_admin();
    }

    public function current(): BookingScope
    {
        $userId = ($this->currentUserId)();
        if ($this->resolved === null || $this->resolvedFor !== $userId) {
            $this->resolvedFor = $userId;
            $this->resolved    = $this->resolve($userId);
        }

        return $this->resolved;
    }

    /**
     * Re-resolves from the account link and weekly schedule rows read LOCK IN SHARE MODE, inside
     * the caller's transaction. An unlink, a trash or a schedule
     * rewrite updates or deletes those rows, so it waits for the caller's commit; one that
     * committed before is what the locking read returns. Replaces the memo.
     */
    public function currentLocked(): BookingScope
    {
        $userId            = ($this->currentUserId)();
        $this->resolvedFor = $userId;
        $this->resolved    = $this->resolve($userId, true);

        return $this->resolved;
    }

    private function resolve(int $userId, bool $locked = false): BookingScope
    {
        if ($userId <= 0) {
            return BookingScope::denyAll();
        }
        if (($this->isSuperAdmin)()) {
            return BookingScope::unrestricted();
        }

        $own      = $this->capChecker->can(BookingScope::CAP_OWN);
        $location = $this->capChecker->can(BookingScope::CAP_LOCATION);

        if (!$own && !$location) {
            return $this->capChecker->can(self::READ_CAP) && $this->capChecker->can(self::READ_ALL_CAP)
                ? BookingScope::unrestricted()
                : BookingScope::denyAll();
        }

        // A link stored before the 2.2.2 migration completed is unverified: it grants nothing.
        if (!$this->linkReadiness->isReady()) {
            return BookingScope::denyAll();
        }

        $employee = $locked ? $this->employees->lockByUserIdForShare($userId) : $this->employees->findByUserId($userId);
        if ($employee === null || $employee->getId() === null || $employee->getStatus() === 'trashed') {
            return BookingScope::denyAll();
        }

        $employeeId  = (int) $employee->getId();
        // The location rule rests on the weekly schedule rows staying locked to the write's COMMIT:
        // on a schedules table not verified InnoDB it grants nothing.
        $location    = $location && $this->scheduleReadiness->isReady();
        $locationIds = !$location ? [] : ($locked
            ? $this->schedules->lockWeeklyLocationIdsForShare($employeeId)
            : $this->schedules->getLocationIds($employeeId));

        return BookingScope::forEmployee($employeeId, $own, $locationIds);
    }
}
