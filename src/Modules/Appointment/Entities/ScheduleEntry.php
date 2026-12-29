<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Entities;

use MinPin\Modules\Appointment\Enums\ScheduleType;

final class ScheduleEntry
{
    public function __construct(
        public readonly int $id,
        public readonly int $employeeId,
        public readonly ?int $locationId,
        public readonly ?int $dayOfWeek,
        public readonly ?string $startDate,
        public readonly ?string $endDate,
        public readonly ?string $startTime,
        public readonly ?string $endTime,
        public readonly ScheduleType $type,
    ) {
    }

    public static function fromRow(array $row): self
    {
        return new self(
            id: (int) $row['id'],
            employeeId: (int) $row['employee_id'],
            locationId: isset($row['location_id']) ? (int) $row['location_id'] : null,
            dayOfWeek: isset($row['day_of_week']) ? (int) $row['day_of_week'] : null,
            startDate: $row['start_date'] ?? null,
            endDate: $row['end_date'] ?? null,
            startTime: $row['start_time'] ?? null,
            endTime: $row['end_time'] ?? null,
            type: ScheduleType::from((string) ($row['type'] ?? 'work')),
        );
    }

    public function isWeekly(): bool
    {
        return $this->dayOfWeek !== null;
    }

    public function appliesToDate(\DateTimeImmutable $date): bool
    {
        if ($this->startDate === null) {
            return false;
        }

        $dateStr = $date->format('Y-m-d');
        $end = $this->endDate ?? $this->startDate;

        return $dateStr >= $this->startDate && $dateStr <= $end;
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'employee_id' => $this->employeeId,
            'location_id' => $this->locationId,
            'day_of_week' => $this->dayOfWeek,
            'start_date' => $this->startDate,
            'end_date' => $this->endDate,
            'start_time' => $this->startTime,
            'end_time' => $this->endTime,
            'type' => $this->type->value,
        ];
    }
}
