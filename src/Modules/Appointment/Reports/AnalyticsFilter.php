<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Reports;

use MinPin\Modules\Appointment\Scope\BookingScope;

/** What the viewer chose, together with what they may see. */
final class AnalyticsFilter
{
    public function __construct(
        public readonly BookingScope $scope,
        public readonly ?int $service = null,
        public readonly ?int $employee = null,
        public readonly ?int $location = null,
        public readonly ?string $status = null,
    ) {
    }

    /** Only some visits of a booking may match, so its money has to be divided between its visits. */
    public function choosesVisits(): bool
    {
        return !$this->scope->isUnrestricted() || $this->service !== null || $this->employee !== null || $this->location !== null;
    }

    /**
     * Condition on the visits in a query where only the visits have employee_id and location_id.
     *
     * @return array{0: string, 1: list<int>}
     */
    public function visits(): array
    {
        [$sql, $args] = $this->scope->reservationCondition();
        foreach (['service_id' => $this->service, 'employee_id' => $this->employee, 'location_id' => $this->location] as $column => $id) {
            if ($id !== null) {
                $sql   .= " AND {$column} = %d";
                $args[] = $id;
            }
        }

        return [$sql, $args];
    }

    /** Is this shift part of the answer? A service has no hours of its own. */
    public function coversShift(int $employee, ?int $location): bool
    {
        return ($this->employee === null || $this->employee === $employee)
            && ($this->location === null || $this->location === $location)
            && $this->scope->allowsReservation($employee, $location);
    }
}
