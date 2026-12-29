<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Entities;

final class ServiceCategory
{
    public const NAME_MAX = 200;

    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly int $sortOrder,
        /** Services in the category, the trashed ones left out. */
        public readonly int $servicesCount,
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['id'],
            (string) $row['name'],
            (int) $row['sort_order'],
            (int) ($row['services_count'] ?? 0),
        );
    }
}
