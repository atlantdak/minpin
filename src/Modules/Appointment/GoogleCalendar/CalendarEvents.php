<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\GoogleCalendar;

use MinPin\Core\Contracts\DataStoreInterface;
use MinPin\Core\Exceptions\DuplicateKeyException;

/** The table of events, and the visits each of them stands for. */
final class CalendarEvents
{
    public const TABLE = 'minpin_calendar_events';

    /** There is something to do in Google. */
    public const WAITING = 'waiting';
    /** Google has the event as the visits need it. */
    public const READY   = 'ready';
    /** Given up: waits for a person, or for a change of the visits. */
    public const FAILED  = 'failed';

    /** Days after a visit during which a change still reaches its event. */
    private const PAST_DAYS = 30;

    private const SAME_SLOT = 'r.employee_id = e.employee_id AND r.start_utc = e.start_utc AND r.end_utc = e.end_utc
        AND r.service_id = e.service_id AND COALESCE(r.location_id, 0) = e.location_id';

    public function __construct(private readonly DataStoreInterface $store)
    {
    }

    /** Google wants a to v and digits. */
    public static function newId(): string
    {
        return bin2hex(random_bytes(16));
    }

    /**
     * Gives a row to every upcoming time with a confirmed booking that has to be in this calendar.
     *
     * @param array<string, mixed> $account
     * @return bool whether there are more
     */
    public function addMissing(array $account, int $limit): bool
    {
        $slots = $this->store->rawQueryOrFail(
            "SELECT DISTINCT r.employee_id, r.service_id, COALESCE(r.location_id, 0) AS location_id, r.start_utc, r.end_utc
               FROM {$this->table('minpin_reservations')} r
               JOIN {$this->table('minpin_bookings')} b ON b.id = r.booking_id
               LEFT JOIN {$this->table(self::TABLE)} e ON e.account_id = %d AND " . self::SAME_SLOT . "
              WHERE e.id IS NULL AND b.status = 'confirmed' AND r.end_utc > %s AND (%d = 0 OR r.employee_id = %d)
              ORDER BY r.start_utc LIMIT %d",
            [(int) $account['id'], CalendarAccounts::now(), (int) $account['employee_id'], (int) $account['employee_id'], $limit],
        );
        foreach ($slots as $slot) {
            try {
                $this->store->insert(self::TABLE, $slot + ['account_id' => (int) $account['id'], 'event_id' => self::newId()]);
            } catch (DuplicateKeyException) {
                // Another run has added it.
            }
        }

        return count($slots) === $limit;
    }

    /**
     * Events to compare with their visits, the soonest first.
     *
     * @return list<int>
     */
    public function toCompare(int $accountId): array
    {
        return array_map('intval', array_column($this->store->rawQueryOrFail(
            "SELECT id FROM {$this->table(self::TABLE)}
              WHERE account_id = %d AND (end_utc > %s OR status = 'waiting') ORDER BY start_utc, id",
            [$accountId, CalendarAccounts::now(-self::PAST_DAYS * DAY_IN_SECONDS)],
        ), 'id'));
    }

    /**
     * @param list<int> $ids
     * @return list<array<string, mixed>> each with "visits": those that still take the time
     */
    public function withVisits(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $marks  = implode(', ', array_fill(0, count($ids), '%d'));
        $events = array_column($this->store->rawQueryOrFail(
            "SELECT e.*, s.title AS service_title, p.name AS employee_name, l.name AS location_name
               FROM {$this->table(self::TABLE)} e
               LEFT JOIN {$this->table('minpin_services')} s ON s.id = e.service_id
               LEFT JOIN {$this->table('minpin_employees')} p ON p.id = e.employee_id
               LEFT JOIN {$this->table('minpin_locations')} l ON l.id = e.location_id
              WHERE e.id IN ({$marks}) ORDER BY e.start_utc, e.id",
            $ids,
        ), null, 'id');
        $visits = $this->store->rawQueryOrFail(
            "SELECT e.id AS event_row, b.id AS booking_id, r.capacity, b.customer_name, b.customer_phone, b.customer_email
               FROM {$this->table(self::TABLE)} e
               JOIN {$this->table('minpin_reservations')} r ON " . self::SAME_SLOT . "
               JOIN {$this->table('minpin_bookings')} b ON b.id = r.booking_id
              WHERE e.id IN ({$marks}) AND b.status IN ('confirmed', 'completed', 'no-show') ORDER BY b.id, r.id",
            $ids,
        );
        foreach ($visits as $visit) {
            $events[$visit['event_row']]['visits'][] = $visit;
        }

        return array_values(array_map(static fn (array $event): array => $event + ['visits' => []], $events));
    }

    /** @return array<string, mixed>|null with "visits" */
    public function find(int $id): ?array
    {
        return $this->withVisits([$id])[0] ?? null;
    }

    /** @param array<string, mixed> $data */
    public function save(int $id, array $data): void
    {
        $this->store->update(self::TABLE, $data, ['id' => $id]);
    }

    public function remove(int $id): void
    {
        $this->store->delete(self::TABLE, ['id' => $id]);
    }

    /** What failed or was put off starts anew. */
    public function retry(int $accountId, ?int $only = null): void
    {
        $this->store->rawQueryOrFail(
            "UPDATE {$this->table(self::TABLE)} SET status = 'waiting', attempts = 0, next_try_gmt = NULL, error = ''
              WHERE account_id = %d AND (%d = 0 OR id = %d) AND status <> 'ready'",
            [$accountId, (int) $only, (int) $only],
        );
    }

    /** The events this customer is named in are written again, however old they are: by then the name is gone from the booking. */
    public function rewriteOf(int $customerId): void
    {
        $ids = array_column($this->store->rawQueryOrFail(
            "SELECT DISTINCT e.id
               FROM {$this->table(self::TABLE)} e
               JOIN {$this->table('minpin_reservations')} r ON " . self::SAME_SLOT . "
               JOIN {$this->table('minpin_bookings')} b ON b.id = r.booking_id
              WHERE b.customer_id = %d",
            [$customerId],
        ), 'id');
        foreach ($ids as $id) {
            $this->save((int) $id, ['sent' => '', 'tried' => '', 'status' => self::WAITING, 'attempts' => 0, 'next_try_gmt' => null]);
        }
    }

    /** @return array{waiting: int, failed: int} */
    public function counts(int $accountId): array
    {
        $counts = array_column($this->store->rawQueryOrFail(
            "SELECT status, COUNT(*) AS n FROM {$this->table(self::TABLE)} WHERE account_id = %d GROUP BY status",
            [$accountId],
        ), 'n', 'status');

        return ['waiting' => (int) ($counts[self::WAITING] ?? 0), 'failed' => (int) ($counts[self::FAILED] ?? 0)];
    }

    /** @return array{error: string, next_try_gmt: string}|null the event that waits for its next try after a failure */
    public function putOff(int $accountId): ?array
    {
        return $this->store->rawQueryOrFail(
            "SELECT error, next_try_gmt FROM {$this->table(self::TABLE)}
              WHERE account_id = %d AND status = 'waiting' AND error <> '' AND next_try_gmt > %s ORDER BY next_try_gmt LIMIT 1",
            [$accountId, CalendarAccounts::now()],
        )[0] ?? null;
    }

    /** @return list<array<string, mixed>> events of the visits of a booking, with the employee_id of the account as "owner" */
    public function ofBooking(int $bookingId): array
    {
        return $this->store->rawQueryOrFail(
            "SELECT DISTINCT e.*, a.employee_id AS owner, r.location_id AS visit_location_id, s.title AS service_title, p.name AS employee_name
               FROM {$this->table('minpin_reservations')} r
               JOIN {$this->table(self::TABLE)} e ON " . self::SAME_SLOT . "
               JOIN {$this->table(CalendarAccounts::TABLE)} a ON a.id = e.account_id
               LEFT JOIN {$this->table('minpin_services')} s ON s.id = e.service_id
               LEFT JOIN {$this->table('minpin_employees')} p ON p.id = e.employee_id
              WHERE r.booking_id = %d ORDER BY e.start_utc, a.employee_id DESC, e.id",
            [$bookingId],
        );
    }

    private function table(string $name): string
    {
        return $this->store->tableName($name);
    }
}
