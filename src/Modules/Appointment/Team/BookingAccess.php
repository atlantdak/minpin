<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Team;

use MinPin\Modules\Appointment\Repositories\EmployeeRepository;
use MinPin\Modules\Appointment\Repositories\LocationRepository;
use MinPin\Modules\Appointment\Repositories\ScheduleRepository;
use MinPin\Modules\Appointment\Scope\BookingScope;
use MinPin\Modules\Appointment\Scope\CurrentUserBookingScope;
use MinPin\WordPress\Rest\CapChecker;
use Closure;

/** Which bookings a user reaches, and what is missing when the role opens none. */
class BookingAccess
{
    /** @var Closure(CapChecker, int, bool): BookingScope */
    private readonly Closure $scopeOf;

    /** @param (Closure(CapChecker, int, bool): BookingScope)|null $scopeOf the rule every booking request goes through */
    public function __construct(
        private readonly EmployeeRepository $employees,
        private readonly ScheduleRepository $schedules,
        private readonly LocationRepository $locations,
        private readonly SiteUsers $users,
        ?Closure $scopeOf = null,
    ) {
        $this->scopeOf = $scopeOf ?? fn (CapChecker $caps, int $userId, bool $isSuperAdmin): BookingScope => (new CurrentUserBookingScope(
            $caps,
            $this->employees,
            $this->schedules,
            static fn (): int => $userId,
            static fn (): bool => $isSuperAdmin,
        ))->current();
    }

    /**
     * `problem` is set only when the user sees no bookings:
     * no_employee | employee_trashed | no_locations | no_access.
     *
     * @return array{employee: ?array{id: int, name: string}, locations: list<string>, problem: ?string}
     */
    public function of(int $userId): array
    {
        $caps     = new CapChecker(fn (string $cap): bool => $this->users->can($userId, $cap));
        $scope    = ($this->scopeOf)($caps, $userId, $this->users->isSuperAdmin($userId));
        $employee = $this->employees->findByUserId($userId);
        $isScoped = $caps->can(BookingScope::CAP_OWN) || $caps->can(BookingScope::CAP_LOCATION);

        $problem = !$scope->matchesNoBookings() ? null : match (true) {
            !$isScoped                              => 'no_access',
            $employee === null                      => 'no_employee',
            $employee->getStatus() === 'trashed'    => 'employee_trashed',
            $caps->can(BookingScope::CAP_LOCATION) => 'no_locations',
            default                                 => 'no_access',
        };

        return [
            'employee'  => $employee === null ? null : ['id' => (int) $employee->getId(), 'name' => $employee->getName()],
            'locations' => array_values(array_map(
                static fn ($location): string => $location->getName(),
                $this->locations->findByIds($scope->locationIds()),
            )),
            'problem'   => $problem,
        ];
    }
}
