<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Reminders;

use MinPin\Core\Contracts\DataStoreInterface;
use MinPin\Core\Exceptions\DuplicateKeyException;
use MinPin\Modules\Appointment\Enums\BookingStatus;

/**
 * Which visits wait for an email about their time, and the record of the emails sent.
 *
 * Before a visit there is one email for all visits of a booking on one day: it belongs to the
 * first of them. After a visit there is one for the booking, once, whatever is corrected in the
 * booking later: it belongs to the visit that ends last. A notification for employees goes to each
 * of them about their own visits, and one with conditions sees only the visits that meet them.
 *
 * The record is written BEFORE the email: a run that dies while sending leaves "sending",
 * and nobody sends that email again. Only an email the mail server refused is retried.
 */
class VisitReminders
{
    public const MAX_ATTEMPTS = 3;

    private const TABLE = 'minpin_visit_reminders';

    private const SENDING = 'sending';

    private const SENT = 'sent';

    private const FAILED = 'failed';

    /** In place of the start of the visit, in the record of an email that a booking gets once. */
    private const ONCE = '1970-01-01 00:00:00';

    /** Days. No visit is longer; lets the query use the index by the start. */
    private const LONGEST_VISIT = 7;

    public function __construct(private readonly DataStoreInterface $store)
    {
    }

    /**
     * Visits with their moment in the period and without this email yet, the earliest first.
     *
     * @param string $after   UTC, not included
     * @param string $until   UTC, included
     * @param int    $afterId continue after this visit of the moment $cursor
     * @return list<array{id: int, booking_id: int, at: string, start_set_gmt: ?string}> "at": the start, or the end for an email after the visit
     */
    public function waiting(TimedEmail $email, string $after, string $until, string $cursor, int $afterId, int $limit): array
    {
        $reservations = $this->store->tableName('minpin_reservations');
        $bookings     = $this->store->tableName('minpin_bookings');
        $reminders    = $this->store->tableName(self::TABLE);
        $statuses     = self::statuses($email->timing->isAfter);
        $marks        = implode(', ', array_fill(0, count($statuses), '%s'));

        $owner = $email->isPerEmployee() ? 'r.id' : 'r.booking_id';
        [$at, $record, $isAnother, $longest] = $email->timing->isAfter
            ? [
                'end',
                "n.reservation_id = {$owner} AND n.visit_start_gmt = '" . self::ONCE . "'",
                'o.end_utc > r.end_utc OR (o.end_utc = r.end_utc AND o.id > r.id)',
                self::LONGEST_VISIT,
            ]
            : [
                'start',
                'n.reservation_id = r.id AND n.visit_start_gmt = r.start_utc',
                'DATE(o.start_local) = DATE(r.start_local) AND (o.start_utc < r.start_utc OR (o.start_utc = r.start_utc AND o.id < r.id))',
                0,
            ];
        $isAnother   = "({$isAnother})" . self::conditions($email, 'o') . ($email->isPerEmployee() ? ' AND o.employee_id = r.employee_id' : '');
        $conditions  = self::conditions($email, 'r') . ($email->needsCustomerEmail() ? " AND b.customer_email <> ''" : '');
        $startsAfter = (new \DateTimeImmutable($after))->modify("-{$longest} days")->format('Y-m-d H:i:s');

        $rows = $this->store->rawQueryOrFail(
            "SELECT r.id, r.booking_id, r.{$at}_utc AS moment, r.start_set_gmt
            FROM {$reservations} r
            INNER JOIN {$bookings} b ON b.id = r.booking_id
            LEFT JOIN {$reminders} n ON n.kind = %s AND {$record}
            WHERE r.start_gmt > %s AND r.start_gmt <= %s
                AND r.{$at}_gmt > %s AND r.{$at}_gmt <= %s
                AND (r.{$at}_utc > %s OR (r.{$at}_utc = %s AND r.id > %d))
                AND b.status IN ({$marks}){$conditions}
                AND (n.id IS NULL OR (n.status = %s AND n.attempts < %d))
                AND NOT EXISTS (SELECT 1 FROM {$reservations} o WHERE o.booking_id = r.booking_id AND {$isAnother})
            ORDER BY r.{$at}_utc, r.id
            LIMIT %d",
            [
                $email->key, $startsAfter, $until, $after, $until, $cursor, $cursor, $afterId,
                ...$statuses, self::FAILED, self::MAX_ATTEMPTS, $limit,
            ],
        );

        return array_map(static fn (array $row): array => [
            'id'            => (int) $row['id'],
            'booking_id'    => (int) $row['booking_id'],
            'at'            => (string) $row['moment'],
            'start_set_gmt' => isset($row['start_set_gmt']) ? (string) $row['start_set_gmt'] : null,
        ], $rows);
    }

    private static function conditions(TimedEmail $email, string $visit): string
    {
        $sql = '';
        foreach (['service_id' => $email->custom?->services, 'employee_id' => $email->custom?->employees] as $column => $ids) {
            $sql .= $ids ? " AND {$visit}.{$column} IN (" . implode(', ', array_map('intval', $ids)) . ')' : '';
        }

        return $sql;
    }

    /** Whether the visit still takes place, or took place, at this time: it may have been cancelled or moved a second ago. */
    public function isOn(bool $isAfter, int $reservationId, string $at): bool
    {
        $reservations = $this->store->tableName('minpin_reservations');
        $bookings     = $this->store->tableName('minpin_bookings');
        $column       = $isAfter ? 'end_utc' : 'start_utc';
        $statuses     = self::statuses($isAfter);
        $marks        = implode(', ', array_fill(0, count($statuses), '%s'));

        return $this->store->rawQueryOrFail(
            "SELECT r.id FROM {$reservations} r INNER JOIN {$bookings} b ON b.id = r.booking_id
            WHERE r.id = %d AND r.{$column} = %s AND b.status IN ({$marks})",
            [$reservationId, $at, ...$statuses],
        ) !== [];
    }

    /** Whether a booking of this status gets the email. A customer who did not come is asked about nothing. */
    public static function suits(bool $isAfter, BookingStatus $status): bool
    {
        return in_array($status->value, self::statuses($isAfter), true);
    }

    /** Whether the email has gone out, or was given up. */
    public function hasRecord(TimedEmail $email, int $bookingId, int $reservationId, string $at): bool
    {
        $row = $this->store->query(self::TABLE, self::subject($email, $bookingId, $reservationId, $at))[0] ?? null;

        return $row !== null && ($row['status'] !== self::FAILED || (int) $row['attempts'] >= self::MAX_ATTEMPTS);
    }

    /** @return int|null the record, null when another run has this email */
    public function claim(TimedEmail $email, int $bookingId, int $reservationId, string $at, string $nowUtc): ?int
    {
        $subject = self::subject($email, $bookingId, $reservationId, $at);
        $row     = $this->store->query(self::TABLE, $subject)[0] ?? null;
        if ($row === null) {
            try {
                return $this->store->insert(self::TABLE, $subject + ['status' => self::SENDING, 'attempts' => 1, 'changed_gmt' => $nowUtc]);
            } catch (DuplicateKeyException) {
                return null;
            }
        }
        $attempts = (int) $row['attempts'];
        if ($row['status'] !== self::FAILED || $attempts >= self::MAX_ATTEMPTS) {
            return null;
        }

        // Of two runs only one finds the row as it was read.
        return $this->store->update(
            self::TABLE,
            ['status' => self::SENDING, 'attempts' => $attempts + 1, 'changed_gmt' => $nowUtc],
            ['id' => (int) $row['id'], 'status' => self::FAILED, 'attempts' => $attempts],
        ) === 1 ? (int) $row['id'] : null;
    }

    public function finish(int $recordId, bool $sent, string $nowUtc): void
    {
        $this->store->update(
            self::TABLE,
            ['status' => $sent ? self::SENT : self::FAILED, 'changed_gmt' => $nowUtc],
            ['id' => $recordId],
        );
    }

    /** The email was not sent and may go out later. */
    public function release(int $recordId): void
    {
        $this->store->delete(self::TABLE, ['id' => $recordId]);
    }

    /** @return array{kind: string, reservation_id: int, visit_start_gmt: string} */
    private static function subject(TimedEmail $email, int $bookingId, int $reservationId, string $at): array
    {
        return ['kind' => $email->key] + ($email->timing->isAfter
            ? ['reservation_id' => $email->isPerEmployee() ? $reservationId : $bookingId, 'visit_start_gmt' => self::ONCE]
            : ['reservation_id' => $reservationId, 'visit_start_gmt' => $at]);
    }

    /** @return list<string> */
    private static function statuses(bool $isAfter): array
    {
        return $isAfter
            ? [BookingStatus::Confirmed->value, BookingStatus::Completed->value]
            : [BookingStatus::Confirmed->value];
    }
}
