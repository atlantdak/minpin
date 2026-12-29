<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest;

use MinPin\Modules\Appointment\Entities\Service;
use MinPin\Modules\Appointment\Rest\Shared\FieldRules;
use WP_Error;

/** The price, duration and number of people one employee has for a service. Null is "as the service". */
final class EmployeeOverrides
{
    /** REST name => column of minpin_service_employees */
    private const COLUMNS = [
        'price'            => 'price_override',
        'duration_minutes' => 'duration_override',
        'min_capacity'     => 'min_capacity_override',
        'max_capacity'     => 'max_capacity_override',
    ];

    /** @return list<array<string, int|string|null>> only the employees who differ from the service */
    public static function of(Service $service): array
    {
        $out = [];
        foreach ($service->getVariations() as $link) {
            $own = [];
            foreach (self::COLUMNS as $name => $column) {
                $value      = $link[$column] ?? null;
                $own[$name] = $value === null || $name === 'price' ? $value : (int) $value;
            }
            if (array_filter($own, static fn (mixed $v): bool => $v !== null) !== []) {
                $out[] = ['employee_id' => (int) $link['employee_id']] + $own;
            }
        }

        return $out;
    }

    /**
     * The overrides a request sets, as columns by employee.
     *
     * @param array<string, mixed> $payload of a service; it may change the employees and the capacity too
     * @return array<int, array<string, int|string|null>>|WP_Error|null null when none were sent
     */
    public static function read(array $payload, Service $service): array|WP_Error|null
    {
        if (!array_key_exists('employee_overrides', $payload)) {
            return null;
        }
        $refuse = static fn (string $message): WP_Error => FieldRules::refuse('employee_overrides', $message);
        $linked = is_array($payload['employees'] ?? null) ? array_map('intval', $payload['employees']) : $service->getEmployeeIds();
        $limits = [
            'min_capacity' => $payload['min_capacity'] ?? $service->getMinCapacity(),
            'max_capacity' => $payload['max_capacity'] ?? $service->getMaxCapacity(),
        ];

        $out = [];
        foreach (is_array($payload['employee_overrides']) ? $payload['employee_overrides'] : [null] as $item) {
            $id = is_array($item) ? FieldRules::whole($item['employee_id'] ?? null, 1) : null;
            if ($id === null || !in_array($id, $linked, true)) {
                return $refuse(__('Own prices can be set only for people who do this service.', 'minpin'));
            }
            $row = [];
            foreach (self::COLUMNS as $name => $column) {
                $value = $item[$name] ?? null;
                $clean = match (true) {
                    $value === null || $value === '' => null,
                    $name === 'price'                => is_scalar($value) && preg_match('/^\d{1,8}(\.\d{1,2})?$/D', (string) $value) === 1 ? (string) $value : false,
                    $name === 'duration_minutes'     => FieldRules::whole($value, 1, 1440) ?? false,
                    default                          => FieldRules::whole($value, 1) ?? false,
                };
                if ($clean === false) {
                    return $refuse(match ($name) {
                        'price'            => __('Enter the own price as a number, for example 12.50, or leave it empty.', 'minpin'),
                        'duration_minutes' => __('The own duration must be 1 to 1440 minutes, or empty.', 'minpin'),
                        default            => __('The number of people must be a whole number, 1 or more.', 'minpin'),
                    });
                }
                $row[$column] = $clean;
            }
            if (
                ($row['min_capacity_override'] !== null || $row['max_capacity_override'] !== null)
                && (int) ($row['min_capacity_override'] ?? $limits['min_capacity']) > (int) ($row['max_capacity_override'] ?? $limits['max_capacity'])
            ) {
                return $refuse(__('“Most people” must not be less than “Fewest people”.', 'minpin'));
            }
            $out[$id] = $row;
        }

        return $out;
    }
}
