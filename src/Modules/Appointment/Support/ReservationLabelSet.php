<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Support;

/**
 * Immutable bundle of resolved id→label maps for a set of reservations.
 *
 * Built by a controller (via EntityLabelResolver, batched across a page of
 * reservations) and passed into ReservationSerializer / BookingsSerializer so the
 * serialized reservation carries human-readable service_name / employee_name /
 * location_name without per-row repository lookups (no N+1). A null lookup (id not
 * in the map, or null id) yields null — the field is always present in view/edit.
 */
final class ReservationLabelSet
{
    /**
     * @param array<int, string> $serviceNames  serviceId  => title
     * @param array<int, string> $employeeNames employeeId => name
     * @param array<int, string> $locationNames locationId => name
     */
    public function __construct(
        private readonly array $serviceNames = [],
        private readonly array $employeeNames = [],
        private readonly array $locationNames = [],
    ) {
    }

    public function serviceName(?int $id): ?string
    {
        return $id !== null ? ($this->serviceNames[$id] ?? null) : null;
    }

    public function employeeName(?int $id): ?string
    {
        return $id !== null ? ($this->employeeNames[$id] ?? null) : null;
    }

    public function locationName(?int $id): ?string
    {
        return $id !== null ? ($this->locationNames[$id] ?? null) : null;
    }
}
