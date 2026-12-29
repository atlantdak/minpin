<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Reports;

use MinPin\Core\Contracts\DataStoreInterface;
use MinPin\Modules\Appointment\Enums\BookingStatus;

/**
 * The numbers of the analytics, added up by the database. Money is in hundredths of the currency.
 *
 * Every method takes what to group by: a part of the period (self::PART) or one of KEYS. Groups
 * come back as `k`; null is a visit without a location, or money of a booking without visits.
 */
final class AnalyticsQuery
{
    public const PART = 'part';

    /** A visit with one of these statuses took, or will take, somebody's time (as on the Overview). */
    private const HELD = ['confirmed', 'pending', 'on-hold', 'completed', 'no-show'];

    /** Slice => its column where visits and bookings are joined. */
    private const KEYS = [
        'service'  => 'service_id',
        'employee' => 'employee_id',
        'location' => 'location_id',
        'status'   => 'status',
        'source'   => 'origin',
        'coupon'   => 'coupon_code',
        'gateway'  => 'gateway',
    ];
    private const VISIT_KEYS = ['service', 'employee', 'location'];

    public function __construct(private readonly DataStoreInterface $store)
    {
    }

    /**
     * Visits by status. A visit belongs to the moment it starts; drafts are not visits.
     *
     * @return list<array{k: string|null, status: string, visits: int}>
     */
    public function visits(AnalyticsPeriod $period, AnalyticsFilter $filter, string $by): array
    {
        [$from, $args] = $this->visitRows($period, $filter, $this->statuses($filter, all: false));

        return array_map(static fn (array $row): array => ['visits' => (int) $row['visits']] + $row, $this->rows(
            "SELECT {$this->key($by, $period, 'r.start_gmt')} AS k, b.status, COUNT(*) AS visits {$from} GROUP BY k, b.status",
            $args,
        ));
    }

    /**
     * Minutes taken from the published employees. Several clients at the same time with the same
     * employee take that time once.
     *
     * @return array<int|string, int>
     */
    public function bookedMinutes(AnalyticsPeriod $period, AnalyticsFilter $filter, string $by): array
    {
        [$from, $args] = $this->visitRows($period, $filter, array_values(array_intersect(self::HELD, $this->statuses($filter))));
        $employees     = $this->store->tableName('minpin_employees');
        $out           = [];
        foreach ($this->rows(
            "SELECT t.k, SUM(DATEDIFF(DATE(t.end_gmt), DATE(t.start_gmt)) * 1440 + HOUR(t.end_gmt) * 60 + MINUTE(t.end_gmt) - HOUR(t.start_gmt) * 60 - MINUTE(t.start_gmt)) AS minutes FROM (
                SELECT DISTINCT {$this->key($by, $period, 'r.start_gmt')} AS k, r.employee_id, r.start_gmt, r.end_gmt {$from}
                AND r.end_gmt > r.start_gmt AND r.employee_id IN (SELECT id FROM `{$employees}` WHERE status = 'published')
             ) t GROUP BY t.k",
            $args,
        ) as $row) {
            $out[$row['k'] ?? ''] = (int) $row['minutes'];
        }

        return $out;
    }

    /**
     * Customers with a visit in the period, each once, in the part of their first visit there. New
     * when they had no visit before the period. A viewer with a scope knows only the visits in it.
     *
     * @return list<array{part: int, is_new: bool, customers: int}>
     */
    public function customers(AnalyticsPeriod $period, AnalyticsFilter $filter): array
    {
        $statuses      = array_values(array_intersect(self::HELD, $this->statuses($filter)));
        [$from, $args] = $this->visitRows($period, $filter, $statuses);
        [$scope, $scopeArgs] = $filter->scope->reservationCondition();
        $held     = self::marks(self::HELD);
        $bookings = $this->store->tableName('minpin_bookings');
        $visits   = $this->store->tableName('minpin_reservations');

        return array_map(static fn (array $row): array => [
            'part' => (int) $row['part'], 'is_new' => (int) $row['had_before'] === 0, 'customers' => (int) $row['customers'],
        ], $this->rows(
            "SELECT c.part, c.had_before, COUNT(*) AS customers FROM (
                SELECT {$period->partSql('f.first_gmt')} AS part, EXISTS (
                    SELECT 1 FROM `{$bookings}` pb JOIN `{$visits}` pr ON pr.booking_id = pb.id
                    WHERE pb.customer_id = f.customer_id AND pb.status IN ({$held}) AND pr.start_gmt < %s AND {$scope}
                ) AS had_before
                FROM (SELECT b.customer_id, MIN(r.start_gmt) AS first_gmt {$from} AND b.customer_id > 0 GROUP BY b.customer_id) f
             ) c GROUP BY c.part, c.had_before",
            [...self::HELD, $period->startGmt(), ...$scopeArgs, ...$args],
        ));
    }

    /**
     * Bookings made with a coupon in the period and not cancelled, and what the coupon took off.
     *
     * @return list<array{k: string|null, currency: string, uses: int, discount: int}>
     */
    public function coupons(AnalyticsPeriod $period, AnalyticsFilter $filter, string $by): array
    {
        [$chosen, $args] = $filter->visits();
        $statuses = array_values(array_intersect(self::HELD, $this->statuses($filter)));

        return array_map(static fn (array $row): array => [
            'k' => $row['k'], 'currency' => (string) $row['currency'], 'uses' => (int) $row['uses'], 'discount' => (int) $row['discount'],
        ], $statuses === [] ? [] : $this->rows(
            "SELECT {$this->key($by, $period, 'b.date_created_gmt')} AS k, b.currency, COUNT(DISTINCT b.id) AS uses, SUM(ROUND(r.discount * 100)) AS discount
             FROM `{$this->store->tableName('minpin_bookings')}` b JOIN `{$this->store->tableName('minpin_reservations')}` r ON r.booking_id = b.id
             WHERE b.status IN (" . self::marks($statuses) . ") AND b.date_created_gmt >= %s AND b.date_created_gmt < %s AND b.coupon_code <> '' AND {$chosen}
             GROUP BY k, b.currency",
            [...$statuses, $period->startGmt(), $period->endGmt(), ...$args],
        ));
    }

    /**
     * Money by RevenueRule.
     *
     * @return list<array{k: string|null, currency: string, received: int, refunded: int, payments: int}>
     */
    public function money(AnalyticsPeriod $period, AnalyticsFilter $filter, string $by): array
    {
        [$ledger, $args] = $this->ledger($period, $filter, in_array($by, self::VISIT_KEYS, true));
        $key = $by === self::PART ? $period->partSql('l.counted_on') : 'l.' . self::KEYS[$by];

        return array_map(static fn (array $row): array => [
            'k' => $row['k'], 'currency' => (string) $row['currency'],
            'received' => (int) $row['received'], 'refunded' => (int) $row['refunded'], 'payments' => (int) $row['payments'],
        ], $this->rows(
            "SELECT {$key} AS k, l.currency, SUM(l.received) AS received, SUM(l.refunded) AS refunded,
                COUNT(DISTINCT CASE WHEN l.is_payment = 1 THEN l.payment_id END) AS payments
             FROM ({$ledger}) l GROUP BY k, l.currency",
            $args,
        ));
    }

    /** @return array<string, int> currency => bookings of the period that brought money */
    public function paidBookings(AnalyticsPeriod $period, AnalyticsFilter $filter): array
    {
        [$ledger, $args] = $this->ledger($period, $filter, false);
        $rows = $this->rows(
            "SELECT t.currency, COUNT(*) AS bookings FROM (
                SELECT l.booking_id, l.currency FROM ({$ledger}) l GROUP BY l.booking_id, l.currency HAVING SUM(l.received) > SUM(l.refunded)
             ) t GROUP BY t.currency",
            $args,
        );

        return array_map('intval', array_column($rows, 'bookings', 'currency'));
    }

    /**
     * What there is to filter by: services, employees and locations with a visit in the period.
     *
     * @return array{service: list<int>, employee: list<int>, location: list<int>}
     */
    public function options(AnalyticsPeriod $period, AnalyticsFilter $filter): array
    {
        [$scope, $args] = $filter->scope->reservationCondition();
        $rows = $this->rows(
            "SELECT service_id, employee_id, location_id FROM `{$this->store->tableName('minpin_reservations')}`
             WHERE start_gmt >= %s AND start_gmt < %s AND {$scope} GROUP BY service_id, employee_id, location_id",
            [$period->startGmt(), $period->endGmt(), ...$args],
        );
        $ids = static fn (string $column): array => array_values(array_unique(array_filter(array_map('intval', array_column($rows, $column)))));

        return ['service' => $ids('service_id'), 'employee' => $ids('employee_id'), 'location' => $ids('location_id')];
    }

    /** @return list<int> the published employees, or the one asked for */
    public function employees(AnalyticsFilter $filter): array
    {
        $rows = $this->rows(
            "SELECT id FROM `{$this->store->tableName('minpin_employees')}` WHERE status = 'published'" . ($filter->employee !== null ? ' AND id = %d' : ''),
            $filter->employee !== null ? [$filter->employee] : [],
        );

        return array_map('intval', array_column($rows, 'id'));
    }

    /**
     * RevenueRule::lines() with the booking of each. Divided between the visits of the booking, by
     * their price, when the answer is about visits; the shares of a line always add up to it.
     *
     * @return array{0: string, 1: list<int|string>}
     */
    private function ledger(AnalyticsPeriod $period, AnalyticsFilter $filter, bool $byVisit): array
    {
        $bookings = $this->store->tableName('minpin_bookings');
        $visits   = $this->store->tableName('minpin_reservations');
        [$lines, $args] = RevenueRule::lines([
            'bookings' => $bookings,
            'payments' => $this->store->tableName('minpin_payments'),
            'refunds'  => $this->store->tableName('minpin_refunds'),
        ], $this->statuses($filter), $period->startGmt(), $period->endGmt());
        $columns = 'm.booking_id, m.payment_id, m.gateway, m.currency, m.counted_on,
            CASE WHEN m.received > 0 THEN 1 ELSE 0 END AS is_payment, b.status, b.coupon_code, b.origin';

        if (!$byVisit && !$filter->choosesVisits()) {
            return [
                "SELECT {$columns}, ROUND(m.received * 100) AS received, ROUND(m.refunded * 100) AS refunded
                 FROM ({$lines}) m JOIN `{$bookings}` b ON b.id = m.booking_id",
                $args,
            ];
        }

        [$chosen, $chosenArgs] = $filter->visits();
        $join  = $filter->choosesVisits() ? 'JOIN' : 'LEFT JOIN';
        $of    = static fn (string $sum, string $more = ''): string =>
            "(SELECT {$sum} FROM `{$visits}` x WHERE x.booking_id = m.booking_id{$more})";
        // Rounded running totals, so the last visit takes what rounding left.
        $share = static fn (string $amount): string => "CASE
            WHEN s.visit_id IS NULL THEN ROUND(s.{$amount} * 100)
            WHEN s.price_all > 0 THEN ROUND(s.{$amount} * 100 * s.price_to / s.price_all) - ROUND(s.{$amount} * 100 * (s.price_to - s.price) / s.price_all)
            ELSE ROUND(s.{$amount} * 100 * s.number / s.visits) - ROUND(s.{$amount} * 100 * (s.number - 1) / s.visits)
            END AS {$amount}";

        return [
            "SELECT s.booking_id, s.payment_id, s.gateway, s.currency, s.counted_on, s.is_payment, s.status, s.coupon_code, s.origin,
                s.service_id, s.employee_id, s.location_id, {$share('received')}, {$share('refunded')}
             FROM (
                SELECT {$columns}, m.received, m.refunded, r.id AS visit_id, r.service_id, r.employee_id, r.location_id, r.total_price AS price,
                    {$of('SUM(x.total_price)')} AS price_all, {$of('SUM(x.total_price)', ' AND x.id <= r.id')} AS price_to,
                    {$of('COUNT(*)')} AS visits, {$of('COUNT(*)', ' AND x.id <= r.id')} AS number
                FROM ({$lines}) m JOIN `{$bookings}` b ON b.id = m.booking_id {$join} `{$visits}` r ON r.booking_id = m.booking_id
                WHERE {$chosen}
             ) s",
            [...$args, ...$chosenArgs],
        ];
    }

    /**
     * @param list<string> $statuses
     * @return array{0: string, 1: list<int|string>} FROM and WHERE
     */
    private function visitRows(AnalyticsPeriod $period, AnalyticsFilter $filter, array $statuses): array
    {
        [$chosen, $args] = $filter->visits();
        $allowed = $statuses === [] ? '1 = 0' : 'b.status IN (' . self::marks($statuses) . ')';

        return [
            "FROM `{$this->store->tableName('minpin_reservations')}` r JOIN `{$this->store->tableName('minpin_bookings')}` b ON b.id = r.booking_id
             WHERE r.start_gmt >= %s AND r.start_gmt < %s AND {$allowed} AND {$chosen}",
            [$period->startGmt(), $period->endGmt(), ...$statuses, ...$args],
        ];
    }

    /** @return list<string> */
    private function statuses(AnalyticsFilter $filter, bool $all = true): array
    {
        $statuses = $filter->status !== null ? [$filter->status] : BookingStatus::schema();

        return $all ? $statuses : array_values(array_diff($statuses, [BookingStatus::Draft->value]));
    }

    private function key(string $by, AnalyticsPeriod $period, string $moment): string
    {
        return $by === self::PART ? $period->partSql($moment) : (in_array($by, self::VISIT_KEYS, true) ? 'r.' : 'b.') . self::KEYS[$by];
    }

    /** @param list<string> $values */
    private static function marks(array $values): string
    {
        return implode(', ', array_fill(0, count($values), '%s'));
    }

    /**
     * @param list<int|string> $args
     * @return list<array<string, mixed>>
     */
    private function rows(string $sql, array $args): array
    {
        return array_values($this->store->rawQueryOrFail($sql, $args));
    }
}
