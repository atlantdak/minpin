<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Entities;

final class SlotOption
{
    public function __construct(
        public readonly int $employeeId,
        public readonly ?int $locationId,
        public readonly int $minCapacity,
        public readonly int $freeCapacity,
    ) {
    }
}
