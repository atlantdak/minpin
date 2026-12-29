<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Settings\Fields;

use MinPin\Modules\Appointment\Rest\Settings\OptionStoreInterface;

/**
 * The WordPress site timezone, kept in two core options exactly the way
 * Settings > General reads and writes it: either a named zone in
 * `timezone_string`, or a manual `UTC±N` offset in `gmt_offset`.
 */
final class WpTimezoneStorage implements FieldStorage
{
    public const ZONE_OPTION = 'timezone_string';
    public const OFFSET_OPTION = 'gmt_offset';

    /** wp_timezone_choice() offset range (wp-includes/functions.php). */
    private const OFFSET_RANGE = [
        -12, -11.5, -11, -10.5, -10, -9.5, -9, -8.5, -8, -7.5, -7, -6.5, -6, -5.5, -5, -4.5, -4, -3.5,
        -3, -2.5, -2, -1.5, -1, -0.5, 0, 0.5, 1, 1.5, 2, 2.5, 3, 3.5, 4, 4.5, 5, 5.5, 5.75, 6,
        6.5, 7, 7.5, 8, 8.5, 8.75, 9, 9.5, 10, 10.5, 11, 11.5, 12, 12.75, 13, 13.75, 14,
    ];

    /**
     * Same as wp-admin/options-general.php: a named zone unless it is empty or
     * an old Etc/GMT mapping, otherwise "UTC+0", "UTC-3", "UTC+5.5".
     */
    public function read(OptionStoreInterface $store, SettingField $field): mixed
    {
        $zone = $store->get(self::ZONE_OPTION, '');
        $zone = is_string($zone) ? $zone : '';

        if ($zone !== '' && !str_contains($zone, 'Etc/GMT')) {
            return $zone;
        }

        $raw = $store->get(self::OFFSET_OPTION, 0);
        $offset = is_numeric($raw) ? (float) $raw : 0.0;

        return self::offsetValue($offset);
    }

    /**
     * Same as wp-admin/options.php: "UTC±N" becomes gmt_offset with an empty
     * timezone_string; a named zone is stored as is and WordPress derives
     * gmt_offset from it.
     */
    public function write(OptionStoreInterface $store, SettingField $field, mixed $value): void
    {
        $value = (string) $value;

        if (preg_match('/^UTC[+-]/', $value) === 1) {
            $store->set(self::OFFSET_OPTION, (string) preg_replace('/UTC\+?/', '', $value));
            $store->set(self::ZONE_OPTION, '');
        } else {
            $store->set(self::ZONE_OPTION, $value);
        }
    }

    /**
     * Manual offsets as WordPress lists them: value "UTC+5.5", label "UTC+5:30".
     *
     * @return list<FieldOption>
     */
    public static function offsetOptions(): array
    {
        $group = function_exists('__') ? __('Manual offsets', 'minpin') : 'Manual offsets';
        $options = [];

        foreach (self::OFFSET_RANGE as $offset) {
            $value = self::offsetValue((float) $offset);
            $label = str_replace(['.25', '.5', '.75'], [':15', ':30', ':45'], $value);
            $options[] = new FieldOption($value, $label, null, $group);
        }

        return $options;
    }

    public static function isValid(string $value): bool
    {
        return self::normalize($value) !== null;
    }

    /**
     * The value to store for an id WordPress accepts, or null if it is not one.
     *
     * Every value returned reads back unchanged. read() folds any id containing
     * "Etc/GMT" into gmt_offset (as options-general.php does), so such ids are
     * turned into the equal manual offset here; the sign of Etc/GMT is inverted
     * (Etc/GMT-3 is UTC+3). Other ids (UTC, GMT, Etc/UTC, US/Eastern) are
     * stored and read back as they are.
     */
    public static function normalize(string $value): ?string
    {
        if ($value === '') {
            return null;
        }

        foreach (self::offsetOptions() as $option) {
            if ($option->value === $value) {
                return $value;
            }
        }

        if (!in_array($value, \DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC), true)) {
            return null;
        }

        if (!str_contains($value, 'Etc/GMT')) {
            return $value;
        }

        if (preg_match('/^Etc\/GMT(?:([+-])(\d{1,2}))?0?$/', $value, $m) !== 1) {
            return null;
        }
        $offset = isset($m[2]) ? ($m[1] === '-' ? 1 : -1) * (int) $m[2] : 0;
        $offset = self::offsetValue((float) $offset);

        foreach (self::offsetOptions() as $option) {
            if ($option->value === $offset) {
                return $offset;
            }
        }

        return null;
    }

    private static function offsetValue(float $offset): string
    {
        if ($offset == 0.0) {
            return 'UTC+0';
        }

        // (string) of a float drops a trailing ".0": -3.0 → "-3", 5.5 → "5.5".
        return $offset < 0 ? 'UTC' . (string) $offset : 'UTC+' . (string) $offset;
    }
}
