<?php
// src/WordPress/Activity/ActivityEventsQuery.php
declare(strict_types=1);

namespace MinPin\WordPress\Activity;

use MinPin\Core\Contracts\DataStoreInterface;
use MinPin\Modules\Appointment\Scope\BookingScope;

/**
 * Thin DB reader for the activity feed. Builds the three event types
 * (booking_new / booking_cancelled / booking_paid) from minpin_bookings'
 * date_created_gmt / date_cancelled_gmt / date_paid_gmt columns, LEFT JOINing
 * the customer name (falling back to the booking's own customer_name
 * snapshot for guest bookings — see ActivityFeed::resolveCustomerName())
 * and the booking's first (earliest-starting) reservation for
 * service_name/start_gmt. Never selects email/phone — those are PII.
 *
 * Every read takes the viewer's booking scope. A restricted one narrows the bookings, picks the first
 * reservation among those in scope, and takes the customer name from the booking's snapshot alone: the
 * profile behind it may belong to somebody whose contact a scoped writer typed.
 *
 * All computation (filtering by subscription, sorting, capping, read state)
 * lives in ActivityFeed, which is pure and unit-tested directly; this
 * class only knows how to fetch rows.
 */
final class ActivityEventsQuery
{
    /** type => bookings column the event's occurred_at_gmt is derived from */
    private const DATE_COLUMN_BY_TYPE = [
        'booking_new' => 'date_created_gmt',
        'booking_cancelled' => 'date_cancelled_gmt',
        'booking_paid' => 'date_paid_gmt',
    ];

    public function __construct(private readonly DataStoreInterface $dataStore)
    {
    }

    /**
     * Events of the window without their details, which are null: the bell counts thousands and shows
     * a few, and withDetails() fills in those.
     *
     * @param string[] $types unknown types are dropped
     * @return array<int, array{key:string,type:string,booking_id:int,occurred_at_gmt:string,customer_name:?string,service_name:?string,start_gmt:?string}>
     */
    public function fetchEvents(int $windowDays, array $types, BookingScope $scope): array
    {
        $cutoffGmt = gmdate('Y-m-d H:i:s', time() - $windowDays * 86400);

        $events = [];
        foreach ($this->filterValidTypes($types) as $type) {
            [[$select], $visibleArgs] = $this->selectPerType('b.id AS booking_id, {date} AS occurred_at_gmt', [$type], $scope);
            $column = self::DATE_COLUMN_BY_TYPE[$type];
            $rows   = $this->dataStore->rawQuery("{$select} AND b.{$column} >= %s ORDER BY b.{$column} DESC, b.id DESC", [...$visibleArgs, $cutoffGmt]);
            array_push($events, ...$this->events(array_map(static fn (array $row): array => ['type' => $type] + $row, $rows)));
        }

        return $events;
    }

    /**
     * Count of full-history events (read AND unread, no time window) across
     * the given types, for the /history endpoint's `total`. Unknown types are
     * dropped; an empty/fully-invalid list is 0 without touching the DB.
     *
     * @param string[] $types
     */
    public function countEvents(array $types, BookingScope $scope): int
    {
        $validTypes = $this->filterValidTypes($types);
        if ($validTypes === []) {
            return 0;
        }

        [$selects, $args] = $this->selectPerType('COUNT(*) AS total', $validTypes, $scope);
        $rows = $this->dataStore->rawQuery(implode("\nUNION ALL\n", $selects), $args);

        return array_sum(array_map('intval', array_column($rows, 'total')));
    }

    /**
     * One page of full-history events (read AND unread, no time window),
     * newest first, paginated in SQL so it stays cheap as history grows.
     *
     * Two queries: (1) a UNION ALL of the newest events of each type,
     * ordered and LIMIT/OFFSET'd in SQL to find which booking rows belong on
     * this page; (2) a single hydration query for just those booking ids'
     * display fields (customer/service/reservation). Doing pagination against the union — rather than
     * hydrating every row up front — is what keeps this cheap regardless of
     * how much history exists.
     *
     * @param string[] $types
     * @return array<int, array{key:string,type:string,booking_id:int,occurred_at_gmt:string,customer_name:?string,service_name:?string,start_gmt:?string}>
     */
    public function fetchEventsPage(array $types, int $limit, int $offset, BookingScope $scope): array
    {
        $validTypes = $this->filterValidTypes($types);
        if ($validTypes === []) {
            return [];
        }

        [$selects, $visibleArgs] = $this->selectPerType('b.id AS booking_id, {date} AS occurred_at_gmt', $validTypes, $scope);
        // Every type gives no more than the page can need, straight from the index on its date.
        $args = [];
        foreach ($selects as $i => $select) {
            $column      = self::DATE_COLUMN_BY_TYPE[$validTypes[$i]];
            $selects[$i] = "SELECT * FROM ({$select} ORDER BY b.{$column} DESC, b.id DESC LIMIT %d) t{$i}";
            $args        = [...$args, ...array_slice($visibleArgs, 0, intdiv(count($visibleArgs), count($selects))), $offset + $limit];
        }
        $sql = 'SELECT * FROM ( ' . implode("\nUNION ALL\n", $selects) . ' ) t ORDER BY occurred_at_gmt DESC, booking_id DESC LIMIT %d OFFSET %d';

        $rows = $this->dataStore->rawQuery($sql, [...$args, $limit, $offset]);
        if ($rows === []) {
            return [];
        }

        return $this->withDetails($this->events($rows), $scope);
    }

    /**
     * The same events with the customer, the service and the time of the first visit.
     *
     * @template TEvent of array{booking_id: int, ...}
     * @param array<int, TEvent> $events
     * @return array<int, TEvent>
     */
    public function withDetails(array $events, BookingScope $scope): array
    {
        $details = $this->hydrateBookings(array_values(array_unique(array_column($events, 'booking_id'))), $scope);

        return array_map(static fn (array $event): array => array_replace($event, $details[$event['booking_id']] ?? []), $events);
    }

    /**
     * @param array<int, array<string, mixed>> $rows booking_id, type and occurred_at_gmt
     * @return array<int, array{key:string,type:string,booking_id:int,occurred_at_gmt:string,customer_name:null,service_name:null,start_gmt:null}>
     */
    private function events(array $rows): array
    {
        $events = [];
        foreach ($rows as $row) {
            $bookingId = (int) $row['booking_id'];
            $occurredAtGmt = self::toGmtString((string) $row['occurred_at_gmt']);
            if ($occurredAtGmt === null) {
                continue; // defensive: NULL/unparseable occurred_at, skip the event
            }

            $events[] = [
                'key' => $row['type'] . ':' . $bookingId,
                'type' => (string) $row['type'],
                'booking_id' => $bookingId,
                'occurred_at_gmt' => $occurredAtGmt,
                'customer_name' => null,
                'service_name' => null,
                'start_gmt' => null,
            ];
        }

        return $events;
    }

    /**
     * Keep only types the internal whitelist recognizes, de-duplicated. Types
     * are never SQL-interpolated beyond this filter, so this is what makes
     * that interpolation safe.
     *
     * @param string[] $types
     * @return string[]
     */
    private function filterValidTypes(array $types): array
    {
        return array_values(array_unique(array_filter(
            $types,
            static fn ($type): bool => is_string($type) && isset(self::DATE_COLUMN_BY_TYPE[$type])
        )));
    }

    /**
     * One SELECT per type, without joins and without a time cutoff, so it covers full history.
     *
     * @param string $columns besides the type; {date} is the column with the time of the event
     * @param string[] $validTypes already passed through filterValidTypes()
     * @return array{0: list<string>, 1: list<int>} SQL of each type; the arguments of all of them, the same for each
     */
    private function selectPerType(string $columns, array $validTypes, BookingScope $scope): array
    {
        [$visible, $visibleArgs] = $this->visible($scope);
        $bookings = $this->dataStore->tableName('minpin_bookings');
        $args     = [];
        $selects  = [];
        foreach ($validTypes as $type) {
            // $type/$dateColumn are never user input — filterValidTypes() has
            // already restricted $type to a DATE_COLUMN_BY_TYPE key, so both
            // are safe to interpolate. Bookings have no separate trash status:
            // draft is the one excluded from admin listings.
            $dateColumn = self::DATE_COLUMN_BY_TYPE[$type];
            $selected   = "'{$type}' AS type, " . str_replace('{date}', "b.{$dateColumn}", $columns);
            $selects[]  = "SELECT {$selected} FROM `{$bookings}` b WHERE b.status != 'draft' AND b.{$dateColumn} IS NOT NULL{$visible}";
            $args       = [...$args, ...$visibleArgs];
        }

        return [$selects, $args];
    }

    /**
     * " AND …" over b.id; nothing for an unrestricted scope.
     *
     * @return array{0: string, 1: list<int>}
     */
    private function visible(BookingScope $scope): array
    {
        if ($scope->isUnrestricted()) {
            return ['', []];
        }
        [$sql, $args] = $scope->bookingCondition($this->dataStore->tableName('minpin_reservations'), 'b.id');

        return [" AND {$sql}", $args];
    }

    /** @param array<string, mixed> $row hydrationSelectSql() row */
    private static function customerName(array $row, BookingScope $scope): ?string
    {
        // Live customer record wins; falls back to the booking-time snapshot
        // (minpin_bookings.customer_name) for guest bookings or when the
        // customer record has no name (fix round 1).
        $record = $scope->isUnrestricted() ? $row['customer_record_name'] : null;

        return ActivityFeed::resolveCustomerName(
            $record !== null ? (string) $record : null,
            $row['booking_customer_name'] !== null ? (string) $row['booking_customer_name'] : null,
        );
    }

    /**
     * Display-field hydration for a specific page of booking ids: customer
     * name (raw pieces — resolved via ActivityFeed::resolveCustomerName())
     * and the booking's first (earliest-starting) reservation's
     * service_name/start_gmt.
     *
     * @param int[] $bookingIds
     * @return array<int, array{customer_name:?string, service_name:?string, start_gmt:?string}>
     */
    private function hydrateBookings(array $bookingIds, BookingScope $scope): array
    {
        if ($bookingIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($bookingIds), '%d'));

        [$select, $selectArgs] = $this->hydrationSelectSql($scope);
        $sql = "SELECT {$select}
                WHERE b.id IN ({$placeholders})";

        $rows = $this->dataStore->rawQuery($sql, [...$selectArgs, ...array_values($bookingIds)]);

        $result = [];
        foreach ($rows as $row) {
            $bookingId = (int) $row['booking_id'];
            $result[$bookingId] = [
                'customer_name' => self::customerName($row, $scope),
                'service_name' => $row['service_name'] !== null ? (string) $row['service_name'] : null,
                'start_gmt' => $row['start_gmt'] !== null ? self::toGmtString((string) $row['start_gmt']) : null,
            ];
        }

        return $result;
    }

    /**
     * The SELECT list + FROM + JOINs of hydrateBookings(): booking id, raw customer-name pieces (resolved by
     * the caller via ActivityFeed::resolveCustomerName()), and the
     * booking's first reservation's service_name/start_gmt. The caller appends
     * its own WHERE.
     *
     * @return array{0: string, 1: list<int>} SQL and its arguments
     */
    private function hydrationSelectSql(BookingScope $scope): array
    {
        [$inScope, $args] = $scope->isUnrestricted() ? ['', []] : $scope->reservationCondition();
        $inScope = $inScope === '' ? '' : " AND {$inScope}";
        $bookings = $this->dataStore->tableName('minpin_bookings');
        $customers = $this->dataStore->tableName('minpin_customers');
        $reservations = $this->dataStore->tableName('minpin_reservations');
        $services = $this->dataStore->tableName('minpin_services');

        return ["b.id AS booking_id,
                       NULLIF(TRIM(CONCAT(COALESCE(c.first_name, ''), ' ', COALESCE(c.last_name, ''))), '') AS customer_record_name,
                       b.customer_name AS booking_customer_name,
                       s.title AS service_name,
                       r.start_gmt AS start_gmt
                FROM `{$bookings}` b
                LEFT JOIN `{$customers}` c ON c.id = b.customer_id
                LEFT JOIN `{$reservations}` r ON r.id = (
                    SELECT r2.id FROM `{$reservations}` r2
                    WHERE r2.booking_id = b.id{$inScope}
                    ORDER BY r2.start_gmt ASC, r2.id ASC
                    LIMIT 1
                )
                LEFT JOIN `{$services}` s ON s.id = r.service_id
                ", $args];
    }

    /**
     * Convert a stored 'Y-m-d H:i:s' datetime to ISO-8601 with Z suffix.
     * Mirrors BookingsSerializer::toGmtString() / ReservationSerializer::toGmtString().
     */
    private static function toGmtString(?string $gmtDatetime): ?string
    {
        if ($gmtDatetime === null || $gmtDatetime === '') {
            return null;
        }
        try {
            $dt = new \DateTimeImmutable($gmtDatetime, new \DateTimeZone('UTC'));
            return $dt->format('Y-m-d\TH:i:s\Z');
        } catch (\Throwable) {
            return null;
        }
    }
}
