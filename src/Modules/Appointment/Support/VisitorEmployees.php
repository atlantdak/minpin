<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Support;

use MinPin\Modules\Appointment\Repositories\ServiceEmployeeRepository;
use MinPin\WordPress\Rest\CapChecker;

/**
 * Which published employees the public addresses name. A visitor gets those who do a published
 * service, the only ones the booking form can offer. The staff gets everyone: the same addresses
 * fill the pickers of the admin.
 */
final class VisitorEmployees
{
    public function __construct(
        private readonly ServiceEmployeeRepository $services,
        private readonly CapChecker $caps,
    ) {
    }

    /** @return list<int>|null null → no limit for this viewer */
    public function onlyIds(): ?array
    {
        $isStaff = $this->caps->can('minpin_read_bookings') || $this->caps->can('minpin_manage_employees');

        return $isStaff ? null : $this->services->findBookableEmployeeIds();
    }
}
