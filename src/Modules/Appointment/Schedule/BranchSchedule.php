<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Schedule;

use MinPin\Modules\Appointment\Scope\BookingScope;
use MinPin\WordPress\Rest\ErrorFactory;
use WP_Error;

/**
 * A colleague's schedule in the hands of a viewer whose scope has locations (a branch manager):
 * rows at those locations are theirs, the rest of the week is somebody else's.
 *
 * Someone else's row is shown as busy time only, so that a shift is not put on top of it, and is
 * never written.
 */
final class BranchSchedule
{
    /** @param list<int> $locationIds BookingScope::locationIds() */
    public function __construct(private readonly array $locationIds)
    {
    }

    public static function of(BookingScope $scope): self
    {
        return new self($scope->locationIds());
    }

    /**
     * The rows as the viewer may see them. A row elsewhere loses its id and its location and is
     * marked `restricted`; a break or a lunch at another location says nothing about being busy
     * and is left out. A row without a location applies everywhere, this branch included.
     *
     * @param list<array<string, mixed>> $rows SchedulesSerializer rows
     * @return list<array<string, mixed>>
     */
    public function view(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            if ($this->isHere($row)) {
                $out[] = $row;
            } elseif (($row['location_id'] ?? null) === null || in_array($row['type'], ['work', 'day_off'], true)) {
                $out[] = array_merge($row, ['id' => null, 'location_id' => null, 'restricted' => true]);
            }
        }

        return $out;
    }

    /**
     * Why these entries may not replace the colleague's rows at the viewer's locations; null when
     * they may. Only shifts at a location of the viewer where the colleague already works: weekly
     * rows are where an account linked to an employee gets its locations from, so a new one is
     * assigned by an unrestricted user alone.
     *
     * An overlap that is in the schedule already is not this save's doing and does not block it.
     *
     * @param list<array<string, mixed>> $weekly  every weekly row of the colleague, as stored
     * @param list<array<string, mixed>> $entries what replaces the rows here
     */
    public function refusal(array $weekly, array $entries): ?WP_Error
    {
        $here      = array_values(array_filter($weekly, $this->isHere(...)));
        $elsewhere = array_filter($weekly, fn (array $row): bool => !$this->isHere($row));
        $allowed   = array_unique(array_map(static fn (array $row): int => (int) $row['location_id'], $here));
        $known     = array_map(self::key(...), $here);

        foreach ($entries as $index => $entry) {
            $location = $entry['location_id'] ?? null;
            if ($location === null || !in_array((int) $location, $allowed, true)) {
                return ErrorFactory::custom(
                    'minpin_schedule_location_out_of_scope',
                    __('You can change shifts only at your locations where this employee already works.', 'minpin'),
                    403,
                    ['index' => $index, 'field' => 'location_id'],
                );
            }
            if (in_array(self::key($entry), $known, true)) {
                continue;
            }
            foreach ($elsewhere as $row) {
                if (self::collide($entry, $row)) {
                    return ErrorFactory::custom(
                        'minpin_schedule_overlap',
                        __('This time overlaps the employee\'s shift or day off outside your locations.', 'minpin'),
                        409,
                        ['index' => $index],
                    );
                }
            }
        }

        return null;
    }

    /** @param array<string, mixed> $row */
    private function isHere(array $row): bool
    {
        return isset($row['location_id']) && in_array((int) $row['location_id'], $this->locationIds, true);
    }

    /**
     * A day off closes the whole day at every location (DaySchedule), so it collides with a shift
     * of that day from either side. Breaks touch only their own location.
     *
     * @param array<string, mixed> $entry
     * @param array<string, mixed> $row
     */
    private static function collide(array $entry, array $row): bool
    {
        if ((int) $entry['day_of_week'] !== (int) $row['day_of_week']) {
            return false;
        }
        $types = [(string) $entry['type'], (string) $row['type']];
        if ($types === ['work', 'work']) {
            return self::time($entry['start_time']) < self::time($row['end_time'])
                && self::time($row['start_time']) < self::time($entry['end_time']);
        }

        return $types === ['work', 'day_off'] || $types === ['day_off', 'work'];
    }

    /** @param array<string, mixed> $row */
    private static function key(array $row): string
    {
        return implode('|', [
            (int) $row['day_of_week'],
            (string) $row['type'],
            self::time($row['start_time'] ?? null),
            self::time($row['end_time'] ?? null),
            (int) $row['location_id'],
        ]);
    }

    /** "09:00" and "09:00:00" are one time; '' when there is none. */
    private static function time(?string $time): string
    {
        return substr((string) $time, 0, 5);
    }
}
