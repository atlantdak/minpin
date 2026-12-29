<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\GoogleCalendar;

use MinPin\Core\Contracts\DataStoreInterface;
use MinPin\Core\Exceptions\DuplicateKeyException;
use MinPin\Core\ValueObjects\DateTimeUtc;
use MinPin\Modules\Appointment\Entities\Reservation;

/**
 * Time taken in the Google calendars of employees who want it closed for booking.
 *
 * Kept by month and read again when it is older than FRESH; before a booking is written it is read
 * at once. When Google does not answer, what was known last stays in force: a silent Google neither
 * opens the time it has closed nor stops people from booking.
 */
final class BusyTimes
{
    public const TABLE = 'minpin_calendar_busy';

    private const FRESH = 5 * 60;
    /** Seconds before Google is asked again after a failure. */
    private const PAUSE = 60;
    /** Months the queue keeps ready, the present one first. */
    private const AHEAD = 3;

    /** Somebody is waiting: seconds for one answer, and for all of them in one request. */
    private const TIMEOUT = 4;
    private const BUDGET  = 6;

    private float $spent = 0.0;
    /** @var array<string, true> account and month asked in this request */
    private array $asked = [];

    public function __construct(
        private readonly DataStoreInterface $store,
        private readonly CalendarAccounts $accounts,
        private readonly CalendarApi $api,
    ) {
    }

    /**
     * The busy time as reservations of nobody: the calculation of free time treats them as any other.
     *
     * @param list<int> $employeeIds
     * @param string $from Y-m-d, UTC
     * @param string $to   Y-m-d, UTC, included
     * @return list<Reservation>
     */
    public function blocking(array $employeeIds, string $from, string $to): array
    {
        $start    = new \DateTimeImmutable($from, new \DateTimeZone('UTC'));
        $end      = (new \DateTimeImmutable($to, new \DateTimeZone('UTC')))->modify('+1 day');
        $blocking = [];
        foreach ($this->accountsOf($employeeIds) as $account) {
            foreach (self::months($start, $end) as $month) {
                foreach ($this->periods($account, $month, self::FRESH) as [$busyFrom, $busyTo]) {
                    if ($busyFrom < $end->getTimestamp() && $busyTo > $start->getTimestamp()) {
                        $blocking[] = self::reservation((int) $account['employee_id'], $busyFrom, $busyTo);
                    }
                }
            }
        }

        return $blocking;
    }

    /**
     * Reads the days around these moments from Google now. Called before the locks and the
     * transaction of a booking, so that the check inside them asks nobody.
     *
     * @param list<int> $employeeIds
     * @param list<\DateTimeImmutable> $moments
     */
    public function refresh(array $employeeIds, array $moments): void
    {
        $accounts = $moments === [] ? [] : $this->accountsOf($employeeIds);
        foreach ($moments as $moment) {
            $moment = $moment->setTimezone(new \DateTimeZone('UTC'));
            foreach (self::months($moment->modify('-2 days'), $moment->modify('+2 days')) as $month) {
                foreach ($accounts as $account) {
                    $this->periods($account, $month, 0);
                }
            }
        }
    }

    /**
     * Keeps the coming months ready, for the queue.
     *
     * @param array<string, mixed> $account
     */
    public function prepare(array $account): void
    {
        if (!$account['read_busy'] || (int) $account['employee_id'] === CalendarAccounts::SHARED) {
            return;
        }
        $first = new \DateTimeImmutable('first day of this month midnight', new \DateTimeZone('UTC'));
        $this->store->rawQueryOrFail(
            "DELETE FROM {$this->store->tableName(self::TABLE)} WHERE account_id = %d AND month < %s",
            [(int) $account['id'], $first->format('Y-m')],
        );
        for ($i = 0; $i < self::AHEAD; $i++) {
            $month = $first->modify("+{$i} months")->format('Y-m');
            $row   = $this->row($account, $month);
            if ($row === null || (string) $row['read_gmt'] <= CalendarAccounts::now(-self::FRESH + 30)) {
                $this->read($account, $month, 10);
            }
        }
    }

    public function forget(int $accountId): void
    {
        $this->store->delete(self::TABLE, ['account_id' => $accountId]);
    }

    /**
     * When the busy time was last read, if Google has not answered since.
     *
     * @return string|null UTC; '' never read; null: all is well
     */
    public function staleSince(int $accountId): ?string
    {
        $rows  = $this->store->rawQueryOrFail(
            "SELECT read_gmt FROM {$this->store->tableName(self::TABLE)}
              WHERE account_id = %d AND (read_gmt IS NULL OR read_gmt < tried_gmt) ORDER BY read_gmt LIMIT 1",
            [$accountId],
        );

        return $rows === [] ? null : (string) $rows[0]['read_gmt'];
    }

    /** @param array<string, mixed> $account @return list<array{int, int}> */
    private function periods(array $account, string $month, int $maxAge): array
    {
        // Anybody can ask about any date.
        if ($month < gmdate('Y-m', time() - DAY_IN_SECONDS) || $month > gmdate('Y-m', time() + 2 * YEAR_IN_SECONDS)) {
            return [];
        }
        $row   = $this->row($account, $month);
        $key   = $account['id'] . ' ' . $month;
        $isOld = $row === null || (string) $row['read_gmt'] <= CalendarAccounts::now(-$maxAge);
        $isOff = $row !== null && (string) $row['read_gmt'] < $row['tried_gmt'] && $row['tried_gmt'] > CalendarAccounts::now(-self::PAUSE);
        if ($isOld && !$isOff && !isset($this->asked[$key])
            && !in_array($account['problem'], GoogleError::FINAL, true)
            && $this->spent < self::BUDGET
        ) {
            $this->asked[$key] = true;
            $started           = microtime(true);
            try {
                $this->read($account, $month, self::TIMEOUT);
            } catch (GoogleError) {
                // What was known last stays in force.
            }
            $this->spent += microtime(true) - $started;
            $row          = $this->row($account, $month);
        }

        return $row === null ? [] : (json_decode((string) $row['periods'], true) ?: []);
    }

    /** @param array<string, mixed> $account */
    private function read(array $account, string $month, int $timeout): void
    {
        $from = new \DateTimeImmutable("{$month}-01 00:00:00", new \DateTimeZone('UTC'));
        try {
            $periods = $this->api->busy($account, $from, $from->modify('+1 month'), $timeout);
        } catch (GoogleError $e) {
            $this->keep($account, $month, []);
            if ($e->reason === 'scopes') {
                // Only this right is missing: MinPin still keeps its calendar.
                $this->accounts->note($account, ['read_busy' => 0, 'problem' => 'busy_scope']);
                throw new GoogleError('busy_scope');
            }
            if (in_array($e->reason, GoogleError::FINAL, true)) {
                $this->accounts->note($account, ['problem' => $e->reason]);
            }
            throw $e;
        }
        $now = CalendarAccounts::now();
        $this->keep($account, $month, ['periods' => (string) wp_json_encode($periods), 'read_gmt' => $now, 'tried_gmt' => $now]);
    }

    /** @param array<string, mixed> $account @param array<string, mixed> $data */
    private function keep(array $account, string $month, array $data): void
    {
        $key  = ['account_id' => (int) $account['id'], 'month' => $month];
        $data += ['tried_gmt' => CalendarAccounts::now()];
        try {
            if ($this->row($account, $month) === null) {
                $this->store->insert(self::TABLE, $key + $data + ['periods' => '[]']);
                return;
            }
        } catch (DuplicateKeyException) {
            // Another request has just added it.
        }
        $this->store->update(self::TABLE, $data, $key);
    }

    /** @param array<string, mixed> $account @return array<string, mixed>|null */
    private function row(array $account, string $month): ?array
    {
        return $this->store->rawQueryOrFail(
            "SELECT * FROM {$this->store->tableName(self::TABLE)} WHERE account_id = %d AND month = %s",
            [(int) $account['id'], $month],
        )[0] ?? null;
    }

    /** @param list<int> $employeeIds @return list<array<string, mixed>> */
    private function accountsOf(array $employeeIds): array
    {
        return $employeeIds === [] ? [] : array_values(array_filter(
            $this->accounts->readingBusy(),
            static fn (array $account): bool => in_array((int) $account['employee_id'], $employeeIds, true),
        ));
    }

    /** @return list<string> Y-m */
    private static function months(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $months = [];
        for ($month = $from->modify('first day of this month midnight'); $month < $to; $month = $month->modify('+1 month')) {
            $months[] = $month->format('Y-m');
        }

        return $months;
    }

    private static function reservation(int $employeeId, int $from, int $to): Reservation
    {
        $start       = DateTimeUtc::fromInstant(new \DateTimeImmutable("@{$from}"), 'UTC');
        $end         = DateTimeUtc::fromInstant(new \DateTimeImmutable("@{$to}"), 'UTC');
        $reservation = new Reservation();
        $reservation->setEmployeeId($employeeId);
        $reservation->setStart($start);
        $reservation->setBufferStart($start);
        $reservation->setEnd($end);
        $reservation->setBufferEnd($end);

        return $reservation;
    }
}
