<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Bookings;

use MinPin\Core\Addons\AddonHook;
use MinPin\Core\Log;

/**
 * What add-ons know about a booking, for its card and the CSV file. Described in
 * docs/addons/extension-points.md. May be answers of the customer, so callers show it only to those
 * who may read customers' contacts, and ask only for bookings the viewer may see.
 *
 * Filter minpin_booking_details: array<string, array{
 *     columns: array<string, string>, values: callable(list<int>): array<int, array<string, string|int|float|null>>
 * }> by the name of the add-on: labels by key, then values of the same keys by booking id.
 */
final class AddonBookingDetails
{
    public const FILTER = 'minpin_booking_details';

    /** @var list<array{columns: array<array-key, string>, values: callable}>|null */
    private ?array $addons = null;

    /** @return list<string> */
    public function labels(): array
    {
        return array_merge([], ...array_map(static fn (array $addon): array => array_values($addon['columns']), $this->addons()));
    }

    /**
     * @param list<int> $bookingIds
     * @return array<int, list<string>> by booking id, in the order of labels()
     */
    public function values(array $bookingIds): array
    {
        $out = array_fill_keys($bookingIds, []);
        foreach ($bookingIds === [] ? [] : $this->addons() as ['columns' => $columns, 'values' => $read]) {
            $known = null;
            try {
                $known = $this->texts($read($bookingIds));
            } catch (\Throwable $e) {
                AddonHook::report(self::FILTER, $e);
            }
            foreach ($bookingIds as $id) {
                foreach (array_keys($columns) as $key) {
                    $out[$id][] = $known === null ? __('Could not be loaded', 'minpin') : $known[$id][$key] ?? '';
                }
            }
        }

        return $out;
    }

    /** @return list<array{label: string, value: string}> what is known about one booking */
    public function of(int $bookingId): array
    {
        $values = $this->values([$bookingId])[$bookingId];
        $rows   = [];
        foreach ($this->labels() as $i => $label) {
            if ($values[$i] !== '') {
                $rows[] = ['label' => $label, 'value' => $values[$i]];
            }
        }

        return $rows;
    }

    /** @return array<int, array<array-key, string>> */
    private function texts(mixed $values): array
    {
        if (!is_array($values)) {
            throw new \UnexpectedValueException('Not a list of bookings.');
        }

        return array_map(static function (mixed $row): array {
            if (!is_array($row) || array_filter($row, static fn (mixed $value): bool => $value !== null && !is_scalar($value)) !== []) {
                throw new \UnexpectedValueException('Not a list of plain values.');
            }

            return array_map('strval', $row);
        }, $values);
    }

    /** @return list<array{columns: array<array-key, string>, values: callable}> */
    private function addons(): array
    {
        if ($this->addons === null) {
            $this->addons = [];
            foreach (AddonHook::read(self::FILTER) ?? [] as $name => $entry) {
                $columns = is_array($entry) ? ($entry['columns'] ?? null) : null;
                if (is_array($columns) && array_filter($columns, 'is_string') === $columns && is_callable($entry['values'] ?? null)) {
                    $this->addons[] = ['columns' => $columns, 'values' => $entry['values']];
                } else {
                    Log::error('MinPin: ' . self::FILTER . " has a wrong entry \"{$name}\"");
                }
            }
        }

        return $this->addons;
    }
}
