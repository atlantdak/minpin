<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Repositories;

use MinPin\Core\Contracts\DataStoreInterface;
use MinPin\Modules\Appointment\Entities\ScheduleEntry;
use MinPin\Modules\Appointment\Enums\ScheduleType;
use Closure;

class ScheduleRepository
{
    /** The "employee" of rows that close the whole business, or one of its locations, on some dates. */
    public const EVERYONE = 0;

    private string $table = 'minpin_schedules';

    public function __construct(
        private readonly DataStoreInterface $dataStore,
    ) {
    }

    /** @return ScheduleEntry[] */
    public function getWeeklySchedule(int $employeeId): array
    {
        $rows = $this->dataStore->query($this->table, ['employee_id' => $employeeId]);
        $entries = [];
        foreach ($rows as $row) {
            $entry = ScheduleEntry::fromRow($row);
            if ($entry->isWeekly()) {
                $entries[] = $entry;
            }
        }
        return $entries;
    }

    /** @return ScheduleEntry[] */
    public function getExceptions(int $employeeId, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $fullTable = $this->dataStore->tableName($this->table);
        $sql = "SELECT * FROM `{$fullTable}` WHERE employee_id IN (%d, %d) AND day_of_week IS NULL AND start_date IS NOT NULL AND start_date <= %s AND end_date >= %s";
        $rows = $this->dataStore->rawQuery($sql, [$employeeId, self::EVERYONE, $to->format('Y-m-d'), $from->format('Y-m-d')]);
        return array_map(fn (array $row) => ScheduleEntry::fromRow($row), $rows);
    }

    public function isDayOff(int $employeeId, \DateTimeImmutable $date): bool
    {
        $exceptions = $this->getExceptions($employeeId, $date, $date);
        foreach ($exceptions as $entry) {
            if ($entry->type === ScheduleType::DayOff && $entry->appliesToDate($date)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Rows of one employee for one date, in start_time order.
     *
     * A date-specific `work` or `day_off` row replaces the weekly rows of that day: only the
     * date-specific rows are returned. Otherwise the weekly rows are returned together with the
     * date-specific `break` and `lunch` rows, so a break entered for one date narrows that day
     * instead of closing it.
     *
     * A row of EVERYONE wins over both: without a location the day is off, with one the work
     * there is taken away.
     *
     * @return ScheduleEntry[]
     */
    public function getWorkingHours(int $employeeId, \DateTimeImmutable $date): array
    {
        $dayOfWeek = (int) $date->format('w'); // 0=Sun..6=Sat

        $fullTable = $this->dataStore->tableName($this->table);
        $sql = "SELECT * FROM `{$fullTable}` WHERE employee_id IN (%d, %d) AND ((day_of_week = %d AND start_date IS NULL) OR (day_of_week IS NULL AND start_date IS NOT NULL AND start_date <= %s AND end_date >= %s)) ORDER BY start_time ASC";
        $rows = $this->dataStore->rawQuery($sql, [$employeeId, self::EVERYONE, $dayOfWeek, $date->format('Y-m-d'), $date->format('Y-m-d')]);

        return self::rowsForDate($rows, $date);
    }

    /**
     * getWorkingHours() for several employees in one query (the Overview day board).
     *
     * @param int[] $employeeIds
     * @return array<int, ScheduleEntry[]> keyed by employee id; an id without rows has an empty list
     */
    public function getWorkingHoursBatch(array $employeeIds, \DateTimeImmutable $date): array
    {
        if ($employeeIds === []) {
            return [];
        }

        $fullTable    = $this->dataStore->tableName($this->table);
        $placeholders = implode(',', array_fill(0, count($employeeIds) + 1, '%d'));
        $sql = "SELECT * FROM `{$fullTable}` WHERE employee_id IN ({$placeholders}) AND ((day_of_week = %d AND start_date IS NULL) OR (day_of_week IS NULL AND start_date IS NOT NULL AND start_date <= %s AND end_date >= %s)) ORDER BY start_time ASC";
        $rows = $this->dataStore->rawQuery($sql, [
            ...array_map('intval', $employeeIds),
            self::EVERYONE,
            (int) $date->format('w'),
            $date->format('Y-m-d'),
            $date->format('Y-m-d'),
        ]);

        $byEmployee = array_fill_keys([...array_map('intval', $employeeIds), self::EVERYONE], []);
        foreach ($rows as $row) {
            $byEmployee[(int) $row['employee_id']][] = $row;
        }
        $closed = $byEmployee[self::EVERYONE];
        unset($byEmployee[self::EVERYONE]);

        return array_map(static fn (array $own): array => self::rowsForDate([...$closed, ...$own], $date), $byEmployee);
    }

    /**
     * getWorkingHours() for several employees and dates in one query (the bookings calendar, free time).
     *
     * @param int[] $employeeIds
     * @param list<string> $dates Y-m-d, ascending
     * @return array<int, array<string, ScheduleEntry[]>> employee id => date => rows
     */
    public function getWorkingHoursForDates(array $employeeIds, array $dates): array
    {
        if ($employeeIds === [] || $dates === []) {
            return [];
        }

        $employeeIds  = array_map('intval', array_values($employeeIds));
        $fullTable    = $this->dataStore->tableName($this->table);
        $placeholders = implode(',', array_fill(0, count($employeeIds) + 1, '%d'));
        $rows = $this->dataStore->rawQuery(
            "SELECT * FROM `{$fullTable}` WHERE employee_id IN ({$placeholders}) AND ((day_of_week IS NOT NULL AND start_date IS NULL)"
                . ' OR (day_of_week IS NULL AND start_date IS NOT NULL AND start_date <= %s AND end_date >= %s)) ORDER BY start_time ASC',
            [...$employeeIds, self::EVERYONE, $dates[count($dates) - 1], $dates[0]],
        );

        $entries = array_fill_keys([...$employeeIds, self::EVERYONE], []);
        foreach ($rows as $row) {
            $entries[(int) $row['employee_id']][] = ScheduleEntry::fromRow($row);
        }

        $result = [];
        foreach ($dates as $date) {
            $day = new \DateTimeImmutable($date);
            foreach ($employeeIds as $id) {
                $result[$id][$date] = self::entriesForDate([...$entries[self::EVERYONE], ...$entries[$id]], $day);
            }
        }

        return $result;
    }

    /**
     * @param array<int, array<string, mixed>> $rows one employee's rows in start_time order, and those of EVERYONE
     * @return ScheduleEntry[]
     */
    private static function rowsForDate(array $rows, \DateTimeImmutable $date): array
    {
        return self::entriesForDate(array_map(ScheduleEntry::fromRow(...), $rows), $date);
    }

    /**
     * @param ScheduleEntry[] $entries one employee's entries in start_time order, and those of EVERYONE
     * @return ScheduleEntry[]
     */
    private static function entriesForDate(array $entries, \DateTimeImmutable $date): array
    {
        $dayOfWeek = (int) $date->format('w'); // 0=Sun..6=Sat
        $dateSpecific = [];
        $inQueryOrder = [];
        $replacesWeekly = false;
        $closed = [];
        foreach ($entries as $entry) {
            if ($entry->employeeId === self::EVERYONE) {
                if ($entry->appliesToDate($date)) {
                    $closed[$entry->locationId ?? 0] = $entry;
                }
            } elseif ($entry->appliesToDate($date)) {
                $dateSpecific[] = $entry;
                $inQueryOrder[] = $entry;
                if ($entry->type === ScheduleType::Work || $entry->type === ScheduleType::DayOff) {
                    $replacesWeekly = true;
                }
            } elseif ($entry->dayOfWeek === $dayOfWeek) {
                $inQueryOrder[] = $entry;
            }
        }

        $day = $replacesWeekly ? $dateSpecific : $inQueryOrder;
        if ($closed === []) {
            return $day;
        }
        if (isset($closed[0])) {
            return [$closed[0]];
        }
        $isWork = static fn (ScheduleEntry $e): bool => $e->type === ScheduleType::Work;
        $open   = array_values(array_filter($day, static fn (ScheduleEntry $e): bool => !$isWork($e) || !isset($closed[$e->locationId ?? 0])));

        // Every shift was at a closed location: a day off, not a day without hours.
        return array_filter($day, $isWork) !== [] && array_filter($open, $isWork) === [] ? [reset($closed)] : $open;
    }

    public function isWorkingAt(int $employeeId, int $locationId, \DateTimeImmutable $date): bool
    {
        $entries = $this->getWorkingHours($employeeId, $date);
        foreach ($entries as $entry) {
            if ($entry->type->isWorkingTime() && $entry->locationId === $locationId) {
                return true;
            }
        }
        return false;
    }

    /** @return int[] */
    public function getLocationIds(int $employeeId): array
    {
        $weekly = $this->getWeeklySchedule($employeeId);
        $ids = [];
        foreach ($weekly as $entry) {
            if ($entry->locationId !== null) {
                $ids[$entry->locationId] = true;
            }
        }
        return array_keys($ids);
    }

    /**
     * Published employees who work at these locations: a weekly row there, or a date-specific `work` row there that
     * ends on $today or later. Weekly rows of any type count, as in getLocationIds().
     *
     * @param list<int> $locationIds none → nobody
     * @return list<int>
     */
    public function getEmployeeIdsAtLocations(array $locationIds, string $today, ?int $employeeId = null): array
    {
        if ($locationIds === []) {
            return [];
        }

        $table     = $this->dataStore->tableName($this->table);
        $employees = $this->dataStore->tableName('minpin_employees');
        $marks = implode(', ', array_fill(0, count($locationIds), '%d'));
        $sql   = "SELECT DISTINCT employee_id FROM `{$table}` WHERE location_id IN ({$marks})"
            . " AND (day_of_week IS NOT NULL OR (start_date IS NOT NULL AND type = 'work' AND end_date >= %s))"
            . " AND employee_id IN (SELECT id FROM `{$employees}` WHERE status = 'published')";
        $args  = [...$locationIds, $today];
        if ($employeeId !== null) {
            $sql   .= ' AND employee_id = %d';
            $args[] = $employeeId;
        }

        return array_map(static fn (array $row): int => (int) $row['employee_id'], $this->dataStore->rawQuery($sql, $args));
    }

    /**
     * getLocationIds() as a locking read (LOCK IN SHARE MODE) inside the caller's transaction
     *: the weekly rows stay locked until it ends, so a schedule
     * rewrite that removes a location waits for the caller's commit. A failed read throws.
     *
     * @return int[]
     * @throws \RuntimeException when the locking read fails
     */
    public function lockWeeklyLocationIdsForShare(int $employeeId): array
    {
        $table = $this->dataStore->tableName($this->table);
        $rows  = $this->dataStore->rawQueryOrFail(
            "SELECT location_id FROM `{$table}` WHERE employee_id = %d AND day_of_week IS NOT NULL LOCK IN SHARE MODE",
            [$employeeId],
        );
        $ids = [];
        foreach ($rows as $row) {
            if (isset($row['location_id']) && $row['location_id'] !== null) {
                $ids[(int) $row['location_id']] = true;
            }
        }

        return array_keys($ids);
    }

    /** @return int[] */
    public function getLocationIdsForDate(int $employeeId, \DateTimeImmutable $date): array
    {
        $entries = $this->getWorkingHours($employeeId, $date);
        $ids = [];
        foreach ($entries as $entry) {
            if ($entry->type->isWorkingTime() && $entry->locationId !== null) {
                $ids[$entry->locationId] = true;
            }
        }
        return array_keys($ids);
    }

    public function hasCustomWorkingHours(int $employeeId, \DateTimeImmutable $date): bool
    {
        $exceptions = $this->getExceptions($employeeId, $date, $date);
        foreach ($exceptions as $entry) {
            if ($entry->appliesToDate($date)) {
                return true;
            }
        }
        return false;
    }

    /** @return ScheduleEntry[] */
    public function getCustomWorkingHours(int $employeeId, \DateTimeImmutable $date): array
    {
        $exceptions = $this->getExceptions($employeeId, $date, $date);
        return array_values(array_filter($exceptions, fn (ScheduleEntry $e) => $e->appliesToDate($date)));
    }

    /** @return int[] */
    public function getEmployeeIdsWithSchedules(): array
    {
        $fullTable = $this->dataStore->tableName($this->table);
        $sql = "SELECT DISTINCT employee_id FROM `{$fullTable}` WHERE employee_id <> %d";
        $rows = $this->dataStore->rawQuery($sql, [self::EVERYONE]);
        return array_map(fn (array $row): int => (int) $row['employee_id'], $rows);
    }

    /**
     * @param int[] $employeeIds
     * @return array<int, ScheduleEntry[]> Keyed by employee_id
     */
    public function getWeeklySchedulesBatch(array $employeeIds): array
    {
        if (empty($employeeIds)) {
            return [];
        }

        $fullTable = $this->dataStore->tableName($this->table);
        $placeholders = implode(',', array_fill(0, count($employeeIds), '%d'));
        $sql = "SELECT * FROM `{$fullTable}` WHERE employee_id IN ({$placeholders}) AND day_of_week IS NOT NULL ORDER BY employee_id, day_of_week, start_time";
        $rows = $this->dataStore->rawQuery($sql, array_map('intval', $employeeIds));

        $result = [];
        foreach ($employeeIds as $id) {
            $result[$id] = [];
        }
        foreach ($rows as $row) {
            $entry = ScheduleEntry::fromRow($row);
            $empId = (int) $row['employee_id'];
            $result[$empId][] = $entry;
        }
        return $result;
    }

    /**
     * Date-specific work rows that end on $from or later, for several employees.
     *
     * @param int[] $employeeIds
     * @return ScheduleEntry[]
     */
    public function getUpcomingWorkExceptions(array $employeeIds, string $from): array
    {
        if ($employeeIds === []) {
            return [];
        }

        $fullTable    = $this->dataStore->tableName($this->table);
        $placeholders = implode(',', array_fill(0, count($employeeIds), '%d'));
        $sql          = "SELECT * FROM `{$fullTable}` WHERE employee_id IN ({$placeholders}) AND day_of_week IS NULL AND start_date IS NOT NULL AND type = 'work' AND end_date >= %s";
        $rows         = $this->dataStore->rawQuery($sql, [...array_map('intval', $employeeIds), $from]);

        return array_map(static fn (array $row): ScheduleEntry => ScheduleEntry::fromRow($row), $rows);
    }

    /**
     * Rows for dates that end on $from or later: the employee's own and those of EVERYONE.
     *
     * @return ScheduleEntry[]
     */
    public function getUpcomingExceptions(int $employeeId, string $from): array
    {
        $rows = $this->dataStore->rawQuery(
            "SELECT * FROM `{$this->dataStore->tableName($this->table)}` WHERE employee_id IN (%d, %d) AND day_of_week IS NULL"
                . ' AND start_date IS NOT NULL AND end_date >= %s ORDER BY start_date ASC, start_time ASC, id ASC',
            [$employeeId, self::EVERYONE, $from],
        );

        return array_map(static fn (array $row): ScheduleEntry => ScheduleEntry::fromRow($row), $rows);
    }

    /**
     * Rows for dates that touch $from..$to (Y-m-d): of these employees and of EVERYONE.
     *
     * @param int[] $employeeIds
     * @return ScheduleEntry[]
     */
    public function getExceptionsBetween(array $employeeIds, string $from, string $to): array
    {
        $marks = implode(',', array_fill(0, count($employeeIds) + 1, '%d'));
        $rows  = $this->dataStore->rawQuery(
            "SELECT * FROM `{$this->dataStore->tableName($this->table)}` WHERE employee_id IN ({$marks}) AND day_of_week IS NULL"
                . ' AND start_date IS NOT NULL AND start_date <= %s AND end_date >= %s ORDER BY start_date ASC, employee_id ASC, id ASC',
            [...array_map('intval', $employeeIds), self::EVERYONE, $to, $from],
        );

        return array_map(static fn (array $row): ScheduleEntry => ScheduleEntry::fromRow($row), $rows);
    }

    /**
     * Writes the rows of one exception in place of some others of the same owner.
     *
     * $judge sees everything under the write's lock, as in saveSchedule(): the rows for dates of the
     * employee and of EVERYONE, the employee's weekly locations and the employee row. It answers with
     * the ids of the rows to replace, or with a verdict that aborts the write.
     *
     * @param list<array{location_id: ?int, start_date: string, end_date: string, start_time: ?string, end_time: ?string, type: string}> $rows
     * @param Closure(ScheduleEntry[], list<int>, ?array<string, mixed>): mixed $judge a list<int>, or the verdict
     * @return mixed null when written, otherwise the verdict
     * @throws \RuntimeException when a statement fails; nothing is written
     */
    public function saveException(int $employeeId, array $rows, Closure $judge): mixed
    {
        return $this->dataStore->transaction(function () use ($employeeId, $rows, $judge): mixed {
            $table     = $this->dataStore->tableName($this->table);
            $employees = $this->dataStore->tableName('minpin_employees');

            $employee = $this->dataStore->rawQueryOrFail(
                "SELECT id, wp_user_id, status FROM `{$employees}` WHERE id = %d FOR UPDATE",
                [$employeeId],
            )[0] ?? null;
            $locked = $this->dataStore->rawQueryOrFail(
                "SELECT * FROM `{$table}` WHERE employee_id IN (%d, %d) ORDER BY id ASC FOR UPDATE",
                [$employeeId, self::EVERYONE],
            );
            $entries = array_map(static fn (array $row): ScheduleEntry => ScheduleEntry::fromRow($row), $locked);
            $places  = [];
            foreach ($entries as $entry) {
                if ($entry->isWeekly() && $entry->locationId !== null) {
                    $places[$entry->locationId] = true;
                }
            }

            $replaced = $judge(
                array_values(array_filter($entries, static fn (ScheduleEntry $e): bool => !$e->isWeekly())),
                array_keys($places),
                $employee,
            );
            if (!is_array($replaced)) {
                return $replaced;
            }
            if ($replaced !== []) {
                $marks = implode(', ', array_fill(0, count($replaced), '%d'));
                $this->dataStore->rawQueryOrFail(
                    "DELETE FROM `{$table}` WHERE employee_id = %d AND day_of_week IS NULL AND id IN ({$marks})",
                    [$employeeId, ...$replaced],
                );
            }
            foreach ($rows as $row) {
                $this->dataStore->insert($this->table, ['employee_id' => $employeeId] + $row);
            }

            return null;
        });
    }

    /** Columns a weekly entry may set; employee_id is assigned by saveSchedule(). */
    public const WEEKLY_ENTRY_FIELDS = ['day_of_week', 'start_time', 'end_time', 'type', 'location_id'];

    /**
     * Replace the employee's weekly rows, keeping date exceptions.
     *
     * One transaction: the employee row and its weekly rows are locked (FOR UPDATE) first, so
     * concurrent writers of one employee's schedule serialize. $guard, when given, judges the
     * write against the location ids and the employee row (id, wp_user_id, status; null when the
     * row is gone) read under that lock — never a value read before it — and any non-null verdict
     * aborts the write and is returned (an account
     * unlinked before the lock is seen here).
     *
     * Every lock and the delete go through rawQueryOrFail(): a failed statement throws and rolls
     * the transaction back instead of reading as "no rows".
     *
     * @param list<array<string, mixed>> $entries
     * @param (Closure(list<int>, ?array<string, mixed>): mixed)|null $guard
     * @return mixed null when written, otherwise the guard's verdict
     * @throws \RuntimeException when a statement fails; nothing is written
     */
    public function saveSchedule(int $employeeId, array $entries, ?Closure $guard = null): mixed
    {
        return $this->dataStore->transaction(function () use ($employeeId, $entries, $guard): mixed {
            $fullTable = $this->dataStore->tableName($this->table);
            $employees = $this->dataStore->tableName('minpin_employees');

            $employeeRows = $this->dataStore->rawQueryOrFail(
                "SELECT id, wp_user_id, status FROM `{$employees}` WHERE id = %d FOR UPDATE",
                [$employeeId],
            );
            $locked = $this->dataStore->rawQueryOrFail(
                "SELECT location_id FROM `{$fullTable}` WHERE employee_id = %d AND day_of_week IS NOT NULL FOR UPDATE",
                [$employeeId],
            );

            if ($guard !== null) {
                $ids = [];
                foreach ($locked as $row) {
                    if (isset($row['location_id']) && $row['location_id'] !== null) {
                        $ids[(int) $row['location_id']] = true;
                    }
                }
                $employee = isset($employeeRows[0]) && is_array($employeeRows[0]) ? $employeeRows[0] : null;
                $verdict  = $guard(array_keys($ids), $employee);
                if ($verdict !== null) {
                    return $verdict;
                }
            }

            // Delete only weekly rows; preserve date-specific exceptions
            // (day_of_week IS NULL AND start_date IS NOT NULL).
            $this->dataStore->rawQueryOrFail(
                "DELETE FROM `{$fullTable}` WHERE employee_id = %d AND day_of_week IS NOT NULL",
                [$employeeId],
            );

            $this->insertWeekly($employeeId, $entries);

            return null;
        });
    }

    /**
     * Replace the employee's weekly rows at some locations and keep every other row.
     *
     * Same transaction and locks as saveSchedule(): $judge gets the weekly rows read under them
     * and answers with the locations to replace, or with a verdict that aborts the write.
     *
     * @param list<array<string, mixed>> $entries
     * @param Closure(list<array<string, mixed>>): mixed $judge a non-empty list<int> of locations, or the verdict
     * @return mixed null when written, otherwise the verdict
     * @throws \RuntimeException when a statement fails; nothing is written
     */
    public function saveScheduleAtLocations(int $employeeId, array $entries, Closure $judge): mixed
    {
        return $this->dataStore->transaction(function () use ($employeeId, $entries, $judge): mixed {
            $table     = $this->dataStore->tableName($this->table);
            $employees = $this->dataStore->tableName('minpin_employees');

            $this->dataStore->rawQueryOrFail("SELECT id FROM `{$employees}` WHERE id = %d FOR UPDATE", [$employeeId]);
            $weekly = $this->dataStore->rawQueryOrFail(
                "SELECT * FROM `{$table}` WHERE employee_id = %d AND day_of_week IS NOT NULL FOR UPDATE",
                [$employeeId],
            );

            $locationIds = $judge($weekly);
            if (!is_array($locationIds) || $locationIds === []) {
                return $locationIds;
            }

            $marks = implode(', ', array_fill(0, count($locationIds), '%d'));
            $this->dataStore->rawQueryOrFail(
                "DELETE FROM `{$table}` WHERE employee_id = %d AND day_of_week IS NOT NULL AND location_id IN ({$marks})",
                [$employeeId, ...$locationIds],
            );
            $this->insertWeekly($employeeId, $entries);

            return null;
        });
    }

    /**
     * Only the weekly columns are written, and employee_id is always the caller's: a nested
     * employee_id, id or date key in an entry must never redirect the row (review P1).
     *
     * @param list<array<string, mixed>> $entries
     */
    private function insertWeekly(int $employeeId, array $entries): void
    {
        foreach ($entries as $entry) {
            $row = array_intersect_key((array) $entry, array_flip(self::WEEKLY_ENTRY_FIELDS));
            $row['employee_id'] = $employeeId;
            $this->dataStore->insert($this->table, $row);
        }
    }
}
