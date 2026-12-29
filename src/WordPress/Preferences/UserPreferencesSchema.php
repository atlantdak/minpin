<?php
// src/WordPress/Preferences/UserPreferencesSchema.php
declare(strict_types=1);

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Messages for the log and for JSON answers, not HTML.

namespace MinPin\WordPress\Preferences;

use MinPin\Modules\Appointment\Enums\BookingOrigin;
use MinPin\Modules\Appointment\Enums\BookingStatus;

/**
 * Whitelist + defaults for user preferences stored under meta key
 * 'minpin_user_preferences'. No versioning in dev phase — add at prod launch.
 */
final class UserPreferencesSchema
{
    private const VALID_DENSITIES = ['comfortable', 'compact'];
    /**
     * Three theme states, not two. 'auto' means NO data-theme attribute on
     * <html>, so prefers-color-scheme decides — it is the default and the
     * most common state. Storing 'light' as the default would kill 'auto'.
     */
    public const VALID_THEMES = ['auto', 'light', 'dark'];
    private const VALID_CALENDAR_VIEWS = ['day', 'week', 'month'];
    /**
     * Subscribed activity-bell event types (Task 4, admin-stage2 owner
     * fixes). Mirrors ActivityFeed::TYPES.
     */
    private const NOTIFICATION_TYPE_KEYS = ['booking_new', 'booking_cancelled', 'booking_paid'];
    /** Mirrors DEFAULT_RATIO / MIN / MAX in useSplitRatio.ts. */
    private const SPLIT_RATIO_DEFAULT = 0.35;
    private const SPLIT_RATIO_MIN = 0.2;
    private const SPLIT_RATIO_MAX = 0.8;

    /**
     * Saved bookings-list views. Mirrors
     * PresetFields in bookingPresets.ts — only these filter keys survive
     * sanitize(); anything else is dropped silently.
     */
    private const MAX_SAVED_VIEWS = 30;
    private const SAVED_VIEW_ID_PATTERN = '/^[A-Za-z0-9_-]{1,64}$/';
    private const SAVED_VIEW_FILTER_KEYS = [
        'when', 'slot_from', 'slot_to', 'status', 'payment_status', 'origin',
        'search', 'employee_id', 'location_id', 'service_id', 'min_total', 'max_total',
    ];
    private const SAVED_VIEW_WHEN_VALUES = ['upcoming', 'today', 'tomorrow', 'next7', 'past'];
    private const SAVED_VIEW_PAYMENT_STATUSES = [
        'unpaid', 'partial', 'paid', 'partially_refunded', 'refunded',
    ];

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return [
            'dashboardLayout' => null,
            'preferredCalendarView' => 'week',
            'density' => 'comfortable',
            'theme' => 'auto',
            'hiddenTips' => [],
            'lastVisitedModule' => null,
            'listPrefs' => new \stdClass(),
            // Bookings UI keys. Real defaults, not null: preferences.schema.ts
            // types them as optional non-null, so null would fail Zod at boot.
            'bookingsSplitRatio' => self::SPLIT_RATIO_DEFAULT,
            'bookingsAuditLogExpanded' => false,
            // Activity bell subscriptions (admin-stage2 Task 4). All three
            // types on by default; unsubscribed types are neither listed nor
            // counted in the feed.
            'activityTypes' => [
                'booking_new' => true,
                'booking_cancelled' => true,
                'booking_paid' => true,
            ],
            // Saved bookings-list views. No production data — a
            // fresh empty list is the correct default, not null (the client
            // schema types it as an optional array).
            'bookingsSavedViews' => [],
        ];
    }

    /**
     * Drop unknown keys + validate known ones. Throws InvalidArgumentException
     * on any value outside whitelist.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function sanitize(array $input): array
    {
        $allowed = array_keys(self::defaults());
        $clean = [];

        foreach ($input as $key => $value) {
            if (!in_array($key, $allowed, true)) {
                continue; // drop unknown
            }

            match ($key) {
                'density' => self::assertIn($value, self::VALID_DENSITIES, 'density'),
                'theme' => self::assertIn($value, self::VALID_THEMES, 'theme'),
                'preferredCalendarView' => self::assertIn($value, self::VALID_CALENDAR_VIEWS, 'preferredCalendarView'),
                'hiddenTips' => self::assertListOfStrings($value, 'hiddenTips'),
                'lastVisitedModule' => self::assertStringOrNull($value, 'lastVisitedModule'),
                'dashboardLayout' => self::assertArrayOrNull($value, 'dashboardLayout'),
                'listPrefs' => self::assertAssocArray($value, 'listPrefs'),
                'bookingsSplitRatio' => self::assertNumberBetween(
                    $value,
                    self::SPLIT_RATIO_MIN,
                    self::SPLIT_RATIO_MAX,
                    'bookingsSplitRatio'
                ),
                'bookingsAuditLogExpanded' => self::assertBool($value, 'bookingsAuditLogExpanded'),
                'activityTypes' => self::assertActivityTypesShape($value, 'activityTypes'),
                'bookingsSavedViews' => self::assertSavedViews($value, 'bookingsSavedViews'),
                default => null,
            };

            // activityTypes is not stored verbatim: unknown sub-keys are
            // dropped and missing sub-keys default to true, so the result is
            // always a complete 3-key map (never merges wrong at the top level).
            if ($key === 'activityTypes') {
                $value = self::normalizeActivityTypes($value);
            }

            // bookingsSavedViews is validated above (throws on any invalid
            // item) and normalized here: unknown filter keys dropped,
            // employee_id/location_id coerced to int, label trimmed, list
            // re-indexed.
            if ($key === 'bookingsSavedViews') {
                $value = self::normalizeSavedViews($value);
            }

            $clean[$key] = $value;
        }

        return $clean;
    }

    /** @param list<string> $allowed */
    private static function assertIn(mixed $value, array $allowed, string $field): void
    {
        if (!in_array($value, $allowed, true)) {
            throw new \InvalidArgumentException(
                "Invalid value for {$field}: must be one of " . implode(', ', $allowed)
            );
        }
    }

    private static function assertListOfStrings(mixed $value, string $field): void
    {
        if (!is_array($value) || $value !== array_values($value)) {
            throw new \InvalidArgumentException("{$field} must be a list");
        }
        foreach ($value as $item) {
            if (!is_string($item)) {
                throw new \InvalidArgumentException("{$field} must contain strings only");
            }
        }
    }

    private static function assertStringOrNull(mixed $value, string $field): void
    {
        if ($value !== null && !is_string($value)) {
            throw new \InvalidArgumentException("{$field} must be string or null");
        }
    }

    private static function assertArrayOrNull(mixed $value, string $field): void
    {
        if ($value !== null && !is_array($value)) {
            throw new \InvalidArgumentException("{$field} must be array or null");
        }
    }

    private static function assertNumberBetween(mixed $value, float $min, float $max, string $field): void
    {
        if ((!is_int($value) && !is_float($value)) || $value < $min || $value > $max) {
            throw new \InvalidArgumentException("{$field} must be a number between {$min} and {$max}");
        }
    }

    private static function assertBool(mixed $value, string $field): void
    {
        if (!is_bool($value)) {
            throw new \InvalidArgumentException("{$field} must be boolean");
        }
    }

    private static function assertAssocArray(mixed $value, string $field): void
    {
        if (!is_array($value) && !($value instanceof \stdClass)) {
            throw new \InvalidArgumentException("{$field} must be array/object");
        }
    }

    private static function assertActivityTypesShape(mixed $value, string $field): void
    {
        if (!is_array($value) && !($value instanceof \stdClass)) {
            throw new \InvalidArgumentException("{$field} must be array/object");
        }

        foreach ((array) $value as $key => $subValue) {
            if (!in_array($key, self::NOTIFICATION_TYPE_KEYS, true)) {
                continue; // unknown sub-key — dropped by normalizeActivityTypes()
            }
            if (!is_bool($subValue)) {
                throw new \InvalidArgumentException("{$field}.{$key} must be boolean");
            }
        }
    }

    /**
     * Keep only the three known keys as booleans; a missing key defaults to
     * true (subscribed).
     *
     * @return array<string, bool>
     */
    private static function normalizeActivityTypes(mixed $value): array
    {
        $input = (array) $value;
        $normalized = [];

        foreach (self::NOTIFICATION_TYPE_KEYS as $key) {
            $normalized[$key] = array_key_exists($key, $input) ? (bool) $input[$key] : true;
        }

        return $normalized;
    }

    // -------------------------------------------------------------------
    // bookingsSavedViews
    // -------------------------------------------------------------------

    /**
     * Full validation of the saved-views list: must be a list of at most
     * MAX_SAVED_VIEWS items, each with a valid id/label/filters. Throws on
     * the first violation; does not mutate $value (normalizeSavedViews()
     * does the reshaping afterwards).
     */
    private static function assertSavedViews(mixed $value, string $field): void
    {
        if (!is_array($value) || $value !== array_values($value)) {
            throw new \InvalidArgumentException("{$field} must be a list");
        }
        if (count($value) > self::MAX_SAVED_VIEWS) {
            throw new \InvalidArgumentException(
                "{$field} must contain at most " . self::MAX_SAVED_VIEWS . ' items'
            );
        }

        $seenIds = [];
        foreach ($value as $item) {
            if (!is_array($item) && !($item instanceof \stdClass)) {
                throw new \InvalidArgumentException("{$field} items must be objects");
            }
            $item = (array) $item;

            $id = $item['id'] ?? null;
            if (!is_string($id) || !preg_match(self::SAVED_VIEW_ID_PATTERN, $id)) {
                throw new \InvalidArgumentException(
                    "{$field} item id must be a string of 1-64 characters matching [A-Za-z0-9_-]"
                );
            }
            if (isset($seenIds[$id])) {
                throw new \InvalidArgumentException("{$field} contains duplicate id: {$id}");
            }
            $seenIds[$id] = true;

            $label = $item['label'] ?? null;
            if (!is_string($label) || mb_strlen(trim($label)) < 1 || mb_strlen(trim($label)) > 60) {
                throw new \InvalidArgumentException("{$field} item label must be 1-60 characters after trim");
            }

            self::assertSavedViewFilters($item['filters'] ?? null, $field);
        }
    }

    /**
     * `filters` keeps only the known keys; unknown keys are dropped (not an
     * error). An item with no valid filter keys throws — there is nothing
     * left to save.
     */
    private static function assertSavedViewFilters(mixed $filters, string $field): void
    {
        if (!is_array($filters) && !($filters instanceof \stdClass)) {
            throw new \InvalidArgumentException("{$field} item filters must be an object");
        }
        $filters = (array) $filters;

        $validKeyCount = 0;
        foreach ($filters as $key => $filterValue) {
            if (!in_array($key, self::SAVED_VIEW_FILTER_KEYS, true)) {
                continue; // unknown filter key — dropped by normalizeSavedViews()
            }
            $validKeyCount++;

            match ($key) {
                'when' => self::assertIn($filterValue, self::SAVED_VIEW_WHEN_VALUES, "{$field}.filters.when"),
                'slot_from' => self::assertSavedViewDate($filterValue, "{$field}.filters.slot_from"),
                'slot_to' => self::assertSavedViewDate($filterValue, "{$field}.filters.slot_to"),
                'status' => self::assertSavedViewStatuses($filterValue, "{$field}.filters.status"),
                'payment_status' => self::assertSavedViewPaymentStatuses(
                    $filterValue,
                    "{$field}.filters.payment_status"
                ),
                'origin' => self::assertSavedViewOrigins($filterValue, "{$field}.filters.origin"),
                'search' => self::assertSavedViewSearch($filterValue, "{$field}.filters.search"),
                'employee_id' => self::assertSavedViewPositiveIntLike($filterValue, "{$field}.filters.employee_id"),
                'location_id' => self::assertSavedViewPositiveIntLike($filterValue, "{$field}.filters.location_id"),
                'service_id' => self::assertSavedViewPositiveIntLike($filterValue, "{$field}.filters.service_id"),
                'min_total' => self::assertSavedViewDecimalString($filterValue, "{$field}.filters.min_total"),
                'max_total' => self::assertSavedViewDecimalString($filterValue, "{$field}.filters.max_total"),
                default => null,
            };
        }

        if ($validKeyCount === 0) {
            throw new \InvalidArgumentException("{$field} item must have at least one valid filter key");
        }
    }

    private static function assertSavedViewDate(mixed $value, string $field): void
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            throw new \InvalidArgumentException("{$field} must be a YYYY-MM-DD date string");
        }
    }

    private static function assertSavedViewStatuses(mixed $value, string $field): void
    {
        if (!is_array($value) || $value !== array_values($value) || count($value) === 0) {
            throw new \InvalidArgumentException("{$field} must be a non-empty list");
        }

        $known = BookingStatus::schema();
        // Every status at most once — a longer list can only be repeats (stored bloat), never a filter.
        if (count($value) > count($known)) {
            throw new \InvalidArgumentException(
                "{$field} must contain at most " . count($known) . ' statuses'
            );
        }
        foreach ($value as $status) {
            if (!is_string($status) || !in_array($status, $known, true)) {
                throw new \InvalidArgumentException("{$field} contains an unknown status");
            }
        }
    }

    /**
     * `payment_status` accepts a single known string (views saved with one status) OR
     * a non-empty list of unique known values, capped at 5. Anything else
     * throws, matching the other saved-view filter validators.
     */
    private static function assertSavedViewPaymentStatuses(mixed $value, string $field): void
    {
        if (is_string($value)) {
            self::assertIn($value, self::SAVED_VIEW_PAYMENT_STATUSES, $field);
            return;
        }

        if (!is_array($value) || $value !== array_values($value) || count($value) === 0) {
            throw new \InvalidArgumentException("{$field} must be a known string or a non-empty list");
        }
        if (count($value) > 5) {
            throw new \InvalidArgumentException("{$field} must contain at most 5 values");
        }

        $seen = [];
        foreach ($value as $item) {
            if (!is_string($item) || !in_array($item, self::SAVED_VIEW_PAYMENT_STATUSES, true)) {
                throw new \InvalidArgumentException("{$field} contains an unknown value");
            }
            if (isset($seen[$item])) {
                throw new \InvalidArgumentException("{$field} must not contain duplicates");
            }
            $seen[$item] = true;
        }
    }

    private static function assertSavedViewOrigins(mixed $value, string $field): void
    {
        if (!is_array($value) || $value === [] || array_diff(array_map(static fn (mixed $v): string => is_string($v) ? $v : '', $value), BookingOrigin::filterValues()) !== []) {
            throw new \InvalidArgumentException("{$field} must be a non-empty list of known sources");
        }
    }

    private static function assertSavedViewSearch(mixed $value, string $field): void
    {
        if (!is_string($value) || mb_strlen($value) > 100) {
            throw new \InvalidArgumentException("{$field} must be a string of at most 100 characters");
        }
    }

    private static function assertSavedViewPositiveIntLike(mixed $value, string $field): void
    {
        if (is_int($value) && $value > 0) {
            return;
        }
        if (is_string($value) && preg_match('/^\d+$/', $value) && (int) $value > 0) {
            return;
        }

        throw new \InvalidArgumentException("{$field} must be a positive integer");
    }

    private static function assertSavedViewDecimalString(mixed $value, string $field): void
    {
        if (!is_string($value) || !preg_match('/^\d+(\.\d{1,2})?$/', $value)) {
            throw new \InvalidArgumentException("{$field} must be a decimal string like 12.34");
        }
    }

    /**
     * Reshape an already-valid list (assertSavedViews() ran first and would
     * have thrown): drop unknown filter keys, coerce employee_id/location_id/
     * service_id to int, trim the label, re-index the list.
     *
     * @return list<array{id: string, label: string, filters: array<string, mixed>}>
     */
    private static function normalizeSavedViews(mixed $value): array
    {
        $normalized = [];

        foreach (array_values((array) $value) as $item) {
            $item = (array) $item;
            $filters = (array) ($item['filters'] ?? []);
            $cleanFilters = [];

            foreach (self::SAVED_VIEW_FILTER_KEYS as $key) {
                if (!array_key_exists($key, $filters)) {
                    continue;
                }
                $filterValue = $filters[$key];
                if (in_array($key, ['employee_id', 'location_id', 'service_id'], true)) {
                    $filterValue = (int) $filterValue;
                }
                if ($key === 'status' || $key === 'origin') {
                    $filterValue = array_values(array_unique($filterValue));
                }
                if ($key === 'payment_status' && is_array($filterValue)) {
                    $filterValue = array_values(array_unique($filterValue));
                }
                $cleanFilters[$key] = $filterValue;
            }

            $normalized[] = [
                'id' => (string) $item['id'],
                'label' => trim((string) $item['label']),
                'filters' => $cleanFilters,
            ];
        }

        return $normalized;
    }
}
