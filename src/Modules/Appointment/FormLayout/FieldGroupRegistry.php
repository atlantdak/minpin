<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\FormLayout;

class FieldGroupRegistry
{
    private const GROUPS = [
        'service_selection' => [
            'dependsOn' => [],
            'positionConstraint' => null,
            'required' => true,
            'systemControlled' => false,
        ],
        'employee_selection' => [
            'dependsOn' => ['service_selection'],
            'positionConstraint' => null,
            'required' => false,
            'systemControlled' => false,
        ],
        'location_selection' => [
            'dependsOn' => ['service_selection'],
            'positionConstraint' => null,
            'required' => false,
            'systemControlled' => false,
        ],
        'date_time' => [
            'dependsOn' => ['service_selection'],
            'positionConstraint' => null,
            'required' => true,
            'systemControlled' => false,
        ],
        'customer_info' => [
            'dependsOn' => [],
            'positionConstraint' => null,
            'required' => true,
            'systemControlled' => false,
        ],
        'coupon' => [
            'dependsOn' => ['service_selection'],
            'positionConstraint' => null,
            'required' => false,
            'systemControlled' => true,
        ],
        'payment' => [
            'dependsOn' => ['service_selection', 'date_time', 'customer_info'],
            'positionConstraint' => 'last_or_penultimate',
            'required' => false,
            'systemControlled' => true,
        ],
        'confirmation' => [
            'dependsOn' => ['service_selection', 'date_time', 'customer_info'],
            'positionConstraint' => 'last',
            'required' => true,
            'systemControlled' => false,
        ],
    ];

    /**
     * @return array<string, array{dependsOn: string[], positionConstraint: ?string, required: bool, systemControlled: bool}>
     */
    public static function getAll(): array
    {
        return self::GROUPS;
    }

    /**
     * @return array{dependsOn: string[], positionConstraint: ?string, required: bool, systemControlled: bool}|null
     */
    public static function get(string $id): ?array
    {
        return self::GROUPS[$id] ?? null;
    }

    public static function has(string $id): bool
    {
        return isset(self::GROUPS[$id]);
    }

    /**
     * @return string[]
     */
    public static function getRequiredGroupIds(): array
    {
        return array_keys(array_filter(self::GROUPS, fn (array $g): bool => $g['required']));
    }

    /**
     * @return bool
     */
    public static function isSystemControlled(string $id): bool
    {
        return self::GROUPS[$id]['systemControlled'] ?? false;
    }
}
