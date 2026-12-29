<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Repositories;

use MinPin\Core\Contracts\DataStoreInterface;
use MinPin\Core\Contracts\EntityInterface;
use MinPin\Core\Contracts\EventDispatcherInterface;
use MinPin\Core\Contracts\RepositoryInterface;
use MinPin\Modules\Appointment\Entities\Reservation;
use MinPin\Modules\Appointment\Enums\BookingStatus;
use MinPin\Modules\Appointment\Scope\BookingScope;
use MinPin\Modules\Appointment\Scope\BookingScopeSource;
use MinPin\WordPress\Repository\CollectionCriteria;

class ReservationRepository implements RepositoryInterface
{
    /** Internal criteria key carrying the BookingScope into buildRestQuery(). Never accepted from callers. */
    private const SCOPE_KEY = '__scope';

    private string $table = 'minpin_reservations';

    private ?BookingScopeSource $scopeSource = null;

    /** @var array<int, Reservation> */
    private array $identityMap = [];

    public function __construct(
        private readonly DataStoreInterface $dataStore,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly string $currency = 'USD',
    ) {
    }

    /**
     * A read view limited to the viewer's scope (capability spec D5): findAll, count and findById
     * return in-scope reservations only, filtered on the native employee_id / location_id columns.
     * The view has its own identity map.
     *
     * Child and integrity reads stay unscoped on purpose: findAllByBooking() and
     * findAllByBookingIds() read the children of a booking already authorized as a whole
     * (visibility is whole-booking), and findAllBlocking() feeds availability — scoping it would
     * show a colleague's busy slot as free. Writes and deleteByBooking() are not scoped either.
     */
    public function withScope(BookingScopeSource $source): self
    {
        $clone              = clone $this;
        $clone->scopeSource = $source;
        $clone->identityMap = [];

        return $clone;
    }

    private function scope(): ?BookingScope
    {
        return $this->scopeSource?->current();
    }

    /** @return array<string, mixed> */
    private function scopedCriteria(array $criteria, ?BookingScope $scope): array
    {
        unset($criteria[self::SCOPE_KEY]); // only ever set here
        if ($scope !== null && !$scope->isUnrestricted()) {
            $criteria[self::SCOPE_KEY] = $scope;
        }

        return $criteria;
    }

    /** A reservation the current scope may not see is reported as missing, never as forbidden. */
    private function visible(?Reservation $reservation): ?Reservation
    {
        if ($reservation === null) {
            return null;
        }
        $scope = $this->scope();

        return $scope === null || $scope->allowsReservation($reservation->getEmployeeId(), $reservation->getLocationId())
            ? $reservation
            : null;
    }

    public function findById(int $id): ?EntityInterface
    {
        if (isset($this->identityMap[$id])) {
            return $this->visible($this->identityMap[$id]);
        }

        $row = $this->dataStore->get($this->table, $id);
        if ($row === null) {
            return null;
        }

        return $this->visible($this->hydrate($row));
    }

    /**
     * The reservations of one booking, by id. A status-only revival numbers its errors by this
     * order and the booking response lists `reservations` in it (spec F44, M2a Task 10); without
     * ORDER BY MySQL guarantees no order. findAllByBookingIds() orders the same way.
     *
     * Unscoped on purpose — see ReservationRepository::withScope().
     *
     * @return Reservation[]
     */
    public function findAllByBooking(int $bookingId): array
    {
        $rows = $this->dataStore->query($this->table, ['booking_id' => $bookingId, 'orderby' => 'id ASC']);
        return array_map(fn (array $row): Reservation => $this->hydrate($row), $rows);
    }

    /**
     * Batch-load reservations for multiple bookings in a single query.
     *
     * Issues a single SQL: SELECT * FROM minpin_reservations WHERE booking_id IN (...)
     * Returns a map of bookingId → Reservation[] so callers can inject the result
     * into Booking entities via setReservationsLoader(), eliminating N+1 calls.
     *
     * Used by BookingsController list path (SHOULD FIX 1, M4 round-1).
     *
     * Unscoped on purpose — see ReservationRepository::withScope().
     *
     * @param int[] $bookingIds
     * @return array<int, Reservation[]>  Map of bookingId → reservations
     */
    public function findAllByBookingIds(array $bookingIds): array
    {
        if (empty($bookingIds)) {
            return [];
        }

        $table = $this->dataStore->tableName($this->table);
        $ph    = implode(', ', array_fill(0, count($bookingIds), '%d'));
        $sql   = "SELECT * FROM `{$table}` WHERE booking_id IN ({$ph}) ORDER BY id ASC";

        $rows = $this->dataStore->rawQuery($sql, array_values($bookingIds));

        $map = [];
        foreach ($rows as $row) {
            $entity = $this->hydrate($row);
            $bid    = (int) ($row['booking_id'] ?? 0);
            if ($bid > 0) {
                $map[$bid][] = $entity;
            }
        }

        // Ensure every requested booking_id has an entry (even if empty)
        foreach ($bookingIds as $bid) {
            if (!isset($map[$bid])) {
                $map[$bid] = [];
            }
        }

        return $map;
    }

    /**
     * Find all reservations belonging to bookings with blocking statuses.
     * Used by AvailabilityCalculator.
     *
     * Unscoped on purpose — see ReservationRepository::withScope().
     *
     * @param array{employee_id?: int|int[], from_date?: string, to_date?: string, booking_not_in?: int[]} $args
     * @return Reservation[]
     */
    public function findAllBlocking(array $args): array
    {
        $reservations = $this->dataStore->tableName('minpin_reservations');
        $bookings = $this->dataStore->tableName('minpin_bookings');
        $statuses = array_map(fn ($s) => $s->value, BookingStatus::blockingStatuses());
        $placeholders = implode(', ', array_fill(0, count($statuses), '%s'));

        $sql = "SELECT r.* FROM `{$reservations}` r
                INNER JOIN `{$bookings}` b ON r.booking_id = b.id
                WHERE b.status IN ({$placeholders})";
        $params = $statuses;

        if (isset($args['employee_id'])) {
            $employeeIds = array_map('intval', array_values((array) $args['employee_id']));
            if ($employeeIds === []) {
                return [];
            }
            $sql .= ' AND r.employee_id IN (' . implode(', ', array_fill(0, count($employeeIds), '%d')) . ')';
            array_push($params, ...$employeeIds);
        }
        if (isset($args['from_date'])) {
            $sql .= ' AND r.end_utc > %s';
            $params[] = $args['from_date'] . ' 00:00:00';
        }
        if (isset($args['to_date'])) {
            $sql .= ' AND r.start_utc < %s';
            $params[] = $args['to_date'] . ' 23:59:59';
        }
        if (!empty($args['booking_not_in'])) {
            $notInPlaceholders = implode(', ', array_fill(0, count($args['booking_not_in']), '%d'));
            $sql .= " AND r.booking_id NOT IN ({$notInPlaceholders})";
            $params = array_merge($params, $args['booking_not_in']);
        }

        $rows = $this->dataStore->rawQuery($sql, $params);
        return array_map(fn (array $row) => $this->hydrate($row), $rows);
    }

    /**
     * Visits still expected to happen that touch [$from, $to), as plain rows in order of time.
     *
     * Unscoped on purpose, like findAllBlocking().
     *
     * @return list<array<string, mixed>>
     */
    public function findExpectedRows(\DateTimeImmutable $from, \DateTimeImmutable $to, ?int $employeeId, ?int $locationId): array
    {
        $reservations = $this->dataStore->tableName('minpin_reservations');
        $bookings     = $this->dataStore->tableName('minpin_bookings');
        $statuses     = array_map(static fn (BookingStatus $s): string => $s->value, BookingStatus::activeStatuses());
        $marks        = implode(', ', array_fill(0, count($statuses), '%s'));
        $sql  = "SELECT r.booking_id, r.employee_id, r.service_id, r.location_id, r.start_gmt, r.end_gmt, b.customer_id, b.customer_name
                FROM `{$reservations}` r INNER JOIN `{$bookings}` b ON b.id = r.booking_id
                WHERE b.status IN ({$marks}) AND r.end_gmt > %s AND r.start_gmt < %s";
        $args = [...$statuses, gmdate('Y-m-d H:i:s', $from->getTimestamp()), gmdate('Y-m-d H:i:s', $to->getTimestamp())];
        foreach (['employee_id' => $employeeId, 'location_id' => $locationId] as $column => $id) {
            if ($id !== null) {
                $sql   .= " AND r.{$column} = %d";
                $args[] = $id;
            }
        }

        return $this->dataStore->rawQuery($sql . ' ORDER BY r.start_gmt ASC, r.id ASC', $args);
    }

    /**
     * Light rows of the visits that touch [$fromGmt, $toGmt), in start order, with the status and
     * the customer of their booking: one query, no entities. Scoped.
     *
     * A visit fits one working day, so none that started over a day before the range reaches it;
     * that lower bound keeps the search inside the start_gmt indexes.
     *
     * @param list<string> $statuses booking statuses, not empty
     * @param array{employee_id?: int, location_id?: int, service_id?: int} $only
     * @return list<array<string, mixed>>
     */
    public function findCalendarRows(string $fromGmt, string $toGmt, array $statuses, array $only, int $limit): array
    {
        $reservations = $this->dataStore->tableName($this->table);
        $bookings     = $this->dataStore->tableName('minpin_bookings');
        $lowerBound   = (new \DateTimeImmutable($fromGmt))->modify('-1 day')->format('Y-m-d H:i:s');

        $sql = "SELECT r.id, r.booking_id, r.employee_id, r.service_id, r.location_id, r.start_gmt, r.end_gmt, r.capacity,"
            . " b.status, b.customer_id, b.customer_name"
            . " FROM `{$reservations}` r INNER JOIN `{$bookings}` b ON b.id = r.booking_id"
            . ' WHERE r.start_gmt >= %s AND r.start_gmt < %s AND (r.start_gmt >= %s OR r.end_gmt > %s)'
            . ' AND b.status IN (' . implode(', ', array_fill(0, count($statuses), '%s')) . ')';
        $args = [$lowerBound, $toGmt, $fromGmt, $fromGmt, ...$statuses];

        foreach (['employee_id', 'location_id', 'service_id'] as $column) {
            if (isset($only[$column])) {
                $sql   .= " AND r.{$column} = %d";
                $args[] = $only[$column];
            }
        }
        // Bookings have no employee_id or location_id, so the bare columns are the reservation's.
        [$scopeSql, $scopeArgs] = $this->scope()?->reservationCondition() ?? ['1 = 1', []];

        return $this->dataStore->rawQuery(
            "{$sql} AND {$scopeSql} ORDER BY r.start_gmt ASC, r.id ASC LIMIT %d",
            [...$args, ...$scopeArgs, $limit],
        );
    }

    public function deleteByBooking(int $bookingId): void
    {
        $this->dataStore->delete($this->table, ['booking_id' => $bookingId]);
        $this->storeFirstVisit($bookingId);
    }

    /**
     * minpin_bookings.first_visit_gmt: lists of bookings are sorted by it. Every write of a visit
     * goes through this class and keeps it, inside the caller's transaction.
     */
    private function storeFirstVisit(int $bookingId): void
    {
        $bookings     = $this->dataStore->tableName('minpin_bookings');
        $reservations = $this->dataStore->tableName($this->table);
        $this->dataStore->rawQueryOrFail(
            "UPDATE `{$bookings}` SET first_visit_gmt = (SELECT MIN(start_gmt) FROM `{$reservations}` WHERE booking_id = %d),
                updated_at = updated_at WHERE id = %d",
            [$bookingId, $bookingId],
        );
    }

    public function findAll(array $criteria = []): array
    {
        $scope = $this->scope();
        if ($scope?->matchesNoBookings()) {
            return [];
        }
        $criteria = $this->scopedCriteria($criteria, $scope);

        // When __booking_subquery or a restricted scope is present, use the rawQuery path to emit a
        // booking_id IN (SELECT id FROM minpin_bookings WHERE status ...) clause / the scope group.
        if (isset($criteria['__booking_subquery']) || isset($criteria[self::SCOPE_KEY])) {
            [$sql, $args] = $this->buildRestQuery('SELECT *', $criteria);
            $rows = $this->dataStore->rawQuery($sql, $args);
            return array_map(fn (array $row): Reservation => $this->hydrate($row), $rows);
        }

        $criteria = CollectionCriteria::normalize($criteria);
        $rows = $this->dataStore->query($this->table, $criteria);
        return array_map(fn (array $row): Reservation => $this->hydrate($row), $rows);
    }

    public function count(array $criteria = []): int
    {
        $scope = $this->scope();
        if ($scope?->matchesNoBookings()) {
            return 0;
        }
        $criteria = $this->scopedCriteria($criteria, $scope);

        if (isset($criteria['__booking_subquery']) || isset($criteria[self::SCOPE_KEY])) {
            [$sql, $args] = $this->buildRestQuery('SELECT COUNT(*) AS cnt', $criteria);
            $rows = $this->dataStore->rawQuery($sql, $args);
            return (int) ($rows[0]['cnt'] ?? 0);
        }

        $criteria = CollectionCriteria::normalize($criteria);
        unset($criteria['limit'], $criteria['offset'], $criteria['orderby']);
        return $this->dataStore->count($this->table, $criteria);
    }

    /**
     * Build a full SQL query for the REST path, handling __booking_subquery.
     *
     * Supported meta-keys:
     *   __booking_subquery: array with keys 'status' (string) or 'status__in' (array)
     *                       Emits: booking_id IN (SELECT id FROM minpin_bookings WHERE status ...)
     *   __scope:            BookingScope (set only by withScope()); emits its reservationCondition()
     *   page / per_page:    LIMIT / OFFSET (only for SELECT * path, only when per_page is given)
     *
     * All other __* keys are silently ignored.
     *
     * @return array{string, array}
     */
    private function buildRestQuery(string $select, array $criteria): array
    {
        $reservations = $this->dataStore->tableName($this->table);
        $bookings     = $this->dataStore->tableName('minpin_bookings');

        $sql        = "{$select} FROM `{$reservations}`";
        $args       = [];
        $conditions = [];

        $skipKeys = ['page', 'per_page', 'orderby', 'order', '__booking_subquery', '__output_timezone', self::SCOPE_KEY];

        foreach ($criteria as $key => $value) {
            if (in_array($key, $skipKeys, true) || str_starts_with((string) $key, '__')) {
                continue;
            }

            if (preg_match('/^(?P<col>[a-zA-Z_][a-zA-Z0-9_]*?)(?P<op>__in|__not_in|__like|__gte|__lte|__gt|__lt)$/', (string) $key, $m)) {
                $col = $m['col'];
                $op  = $m['op'];
                switch ($op) {
                    case '__in':
                        if (is_array($value) && !empty($value)) {
                            $ph = implode(', ', array_fill(0, count($value), '%s'));
                            $conditions[] = "`{$col}` IN ({$ph})";
                            $args = array_merge($args, array_values($value));
                        }
                        break;
                    case '__gte':
                        $conditions[] = "`{$col}` >= %s";
                        $args[]       = $value;
                        break;
                    case '__lte':
                        $conditions[] = "`{$col}` <= %s";
                        $args[]       = $value;
                        break;
                    case '__gt':
                        $conditions[] = "`{$col}` > %s";
                        $args[]       = $value;
                        break;
                    case '__lt':
                        $conditions[] = "`{$col}` < %s";
                        $args[]       = $value;
                        break;
                }
                continue;
            }

            if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', (string) $key)) {
                continue;
            }
            if (is_array($value)) {
                if (!empty($value)) {
                    $ph = implode(', ', array_fill(0, count($value), '%s'));
                    $conditions[] = "`{$key}` IN ({$ph})";
                    $args = array_merge($args, array_values($value));
                }
            } elseif ($value === null) {
                $conditions[] = "`{$key}` IS NULL";
            } else {
                $conditions[] = "`{$key}` = %s";
                $args[]       = $value;
            }
        }

        // __booking_subquery: booking_id IN (SELECT id FROM bookings WHERE status IN/= ?)
        if (!empty($criteria['__booking_subquery']) && is_array($criteria['__booking_subquery'])) {
            $sub = $criteria['__booking_subquery'];
            if (!empty($sub['status__in']) && is_array($sub['status__in'])) {
                $ph           = implode(', ', array_fill(0, count($sub['status__in']), '%s'));
                $conditions[] = "booking_id IN (SELECT id FROM `{$bookings}` WHERE status IN ({$ph}))";
                $args         = array_merge($args, array_values($sub['status__in']));
            } elseif (!empty($sub['status'])) {
                $conditions[] = "booking_id IN (SELECT id FROM `{$bookings}` WHERE status = %s)";
                $args[]       = $sub['status'];
            }
        }

        // --- staff scope (capability spec D5, §5.1) — its own parenthesised group, AND-ed ---
        if (($criteria[self::SCOPE_KEY] ?? null) instanceof BookingScope) {
            [$scopeSql, $scopeArgs] = $criteria[self::SCOPE_KEY]->reservationCondition();
            $conditions[] = $scopeSql;
            $args = array_merge($args, $scopeArgs);
        }

        if (!empty($conditions)) {
            $sql .= ' WHERE ' . implode(' AND ', $conditions);
        }

        // ORDER BY / LIMIT / OFFSET (only for SELECT * path)
        if (stripos($select, 'COUNT') === false) {
            $allowedOrderby = ['id', 'booking_id', 'start_gmt', 'end_gmt', 'created_at'];
            $orderby = $criteria['orderby'] ?? 'id';
            $order   = strtoupper($criteria['order'] ?? 'ASC');
            if (!in_array($orderby, $allowedOrderby, true)) {
                $orderby = 'id';
            }
            if (!in_array($order, ['ASC', 'DESC'], true)) {
                $order = 'ASC';
            }
            $sql .= " ORDER BY `{$orderby}` {$order}";

            // LIMIT / OFFSET only when the caller asked for a page — the same meaning as the
            // DataStore path (CollectionCriteria::normalize()). An unconditional default of 10
            // silently truncated every caller that passes no per_page (capability spec D5).
            if (isset($criteria['per_page'])) {
                $perPage = max(1, (int) $criteria['per_page']);
                $page    = max(1, (int) ($criteria['page'] ?? 1));
                $sql    .= ' LIMIT %d OFFSET %d';
                $args[]  = $perPage;
                $args[]  = ($page - 1) * $perPage;
            }
        }

        return [$sql, $args];
    }

    /**
     * Persist a reservation entity.
     *
     * @param bool $suppressEvents When true, domain events are NOT dispatched.
     *                             Pass true when calling from inside an open DB transaction
     *                             so events only fire after the TX has committed.
     */
    public function save(EntityInterface $entity, bool $suppressEvents = false): void
    {
        /** @var Reservation $entity */
        if ($entity->isNew()) {
            // wp_minpin_reservations has a UNIQUE KEY on uid; every inserted row needs
            // its own value, so the repository assigns one here if no writer set one.
            if ($entity->getUid() === '') {
                $entity->setUid(bin2hex(random_bytes(16)));
            }

            $data = $entity->toArray();
            unset($data['id'], $data['created_at'], $data['updated_at']);
            $data['start_set_gmt'] = gmdate('Y-m-d H:i:s');

            $id = $this->dataStore->insert($this->table, $data);
            $entity->setId($id);
            $this->storeFirstVisit($entity->getBookingId());

            if (!$suppressEvents) {
                $event = new \stdClass();
                $event->reservation = $entity;
                $this->eventDispatcher->dispatch('reservation.created', $event);
            }
        } elseif ($entity->hasChanges()) {
            $data = $entity->getChangedValues();
            if (isset($data['start_utc'])) {
                // Moved: a reminder looks at when the visit got its present time.
                $data['start_set_gmt'] = gmdate('Y-m-d H:i:s');
            }
            $this->dataStore->update(
                $this->table,
                $data,
                ['id' => $entity->getId()],
            );
            if (isset($data['start_utc']) || array_key_exists('start_gmt', $data) || isset($data['booking_id'])) {
                $this->storeFirstVisit($entity->getBookingId());
            }

            if (!$suppressEvents) {
                $event = new \stdClass();
                $event->reservation = $entity;
                $this->eventDispatcher->dispatch('reservation.updated', $event);
            }
        }

        $entity->markClean();
        if ($entity->getId() !== null) {
            $this->identityMap[$entity->getId()] = $entity;
        }
    }

    /**
     * Delete a reservation entity.
     *
     * @param bool $suppressEvents When true, the reservation.deleted event is NOT
     *                             dispatched immediately. Pass true when calling from
     *                             inside an open DB transaction so events only fire
     *                             after the TX has committed.
     */
    public function delete(EntityInterface $entity, bool $suppressEvents = false): void
    {
        /** @var Reservation $entity */
        $this->dataStore->delete($this->table, ['id' => $entity->getId()]);
        $this->storeFirstVisit($entity->getBookingId());

        if (!$suppressEvents) {
            $event = new \stdClass();
            $event->reservation = $entity;
            $this->eventDispatcher->dispatch('reservation.deleted', $event);
        }

        if ($entity->getId() !== null) {
            unset($this->identityMap[$entity->getId()]);
        }
    }

    private function hydrate(array $row): Reservation
    {
        $entity = Reservation::fromRow($row, $this->currency);
        if ($entity->getId() !== null) {
            $this->identityMap[$entity->getId()] = $entity;
        }
        return $entity;
    }
}
