<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Support;

use MinPin\Core\Customers\CustomerRepository;
use MinPin\Modules\Appointment\Repositories\EmployeeRepository;
use MinPin\Modules\Appointment\Repositories\LocationRepository;
use MinPin\Modules\Appointment\Repositories\ServiceRepository;

/**
 * Resolves entity IDs to human-readable labels in batch.
 *
 * The single reusable name-resolution primitive for the admin (Slice 1 shared data
 * foundation). Consumed by the booking/reservation serializers (to inline
 * service_name/employee_name/location_name) and by the Overview reports endpoint.
 * Each method issues at most one batch query per call (no N+1) and omits IDs that
 * do not resolve. Empty input short-circuits without touching a repository.
 */
final class EntityLabelResolver
{
    public function __construct(
        private readonly ServiceRepository $services,
        private readonly EmployeeRepository $employees,
        private readonly LocationRepository $locations,
        private readonly CustomerRepository $customers,
    ) {
    }

    /**
     * @param int[] $ids
     * @return array<int, string> serviceId => title
     */
    public function serviceLabels(array $ids): array
    {
        if (empty($ids)) {
            return [];
        }
        $out = [];
        foreach ($this->services->findByIds($ids) as $id => $service) {
            $out[$id] = $service->getTitle();
        }
        return $out;
    }

    /**
     * @param int[] $ids
     * @return array<int, string> employeeId => name
     */
    public function employeeLabels(array $ids): array
    {
        if (empty($ids)) {
            return [];
        }
        $out = [];
        foreach ($this->employees->findByIds($ids) as $id => $employee) {
            $out[$id] = $employee->getName();
        }
        return $out;
    }

    /**
     * @param int[] $ids
     * @return array<int, string> locationId => name
     */
    public function locationLabels(array $ids): array
    {
        if (empty($ids)) {
            return [];
        }
        $out = [];
        foreach ($this->locations->findByIds($ids) as $id => $location) {
            $out[$id] = $location->getName();
        }
        return $out;
    }

    /**
     * @param int[] $ids
     * @return array<int, string> customerId => display name
     */
    public function customerLabels(array $ids): array
    {
        if (empty($ids)) {
            return [];
        }
        $out = [];
        foreach ($this->customers->findByIds($ids) as $id => $customer) {
            $out[$id] = $customer->getDisplayName();
        }
        return $out;
    }
}
