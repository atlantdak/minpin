<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Repositories;

use MinPin\Core\Contracts\DataStoreInterface;
use MinPin\Core\Contracts\EntityInterface;
use MinPin\Core\Contracts\EventDispatcherInterface;
use MinPin\Core\Contracts\RepositoryInterface;
use MinPin\Modules\Appointment\Entities\Booking;
use MinPin\Modules\Appointment\Enums\BookingStatus;
use MinPin\Modules\Appointment\Scope\BookingScope;
use MinPin\Modules\Appointment\Scope\BookingScopeSource;
use MinPin\WordPress\Repository\CollectionCriteria;

class BookingRepository implements RepositoryInterface
{
    private string $table = 'minpin_bookings';

    /** Internal criteria key carrying the BookingScope into buildRestQuery(). Never accepted from callers. */
    private const SCOPE_KEY = '__scope_subquery';

    /** `orderby` value: the time of the visit; within a visit-date filter, of the visit it matched. */
    public const ORDER_BY_VISIT = 'visit_start';

    /** A search that finds more bookings than this stays a condition of the query. */
    private const SEARCH_IDS_LIMIT = 5000;

    /** @var array<int, Booking> */
    private array $identityMap = [];

    /** @var array{0: string, 1: list<int>|null}|null the last search and what searchIds() found for it */
    private ?array $lastSearch = null;

    private ?BookingScopeSource $scopeSource = null;

    public function __construct(
        private readonly DataStoreInterface $dataStore,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly ReservationRepository $reservationRepo,
        private readonly string $currency = 'USD',
    ) {
    }

    /**
     * A read view limited to the viewer's scope (capability spec D5). findAll, count, findById,
     * findByIdFresh, findByIds, findByUid and the admin-list queries return in-scope rows only.
     * Writes are not scoped here — BookingWritePipeline authorizes rows itself. The view has its
     * own identity map. Integrity reads (availability, locking, payment totals) must keep using
     * an unscoped instance.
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

    /** The restricted scope this view reads under; null when unscoped or unrestricted. */
    public function currentScope(): ?BookingScope
    {
        $scope = $this->scope();

        return $scope !== null && !$scope->isUnrestricted() ? $scope : null;
    }

    /** A booking the current scope may not see is reported as missing (404), never as forbidden. */
    private function visible(?Booking $booking): ?Booking
    {
        if ($booking === null) {
            return null;
        }
        $scope = $this->scope();

        return $scope === null || $scope->allowsBooking($booking) ? $booking : null;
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

    public function findById(int $id): ?Booking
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
     * Read the booking from the database even when the identity map holds it.
     *
     * The new instance replaces the identity-map entry and carries a new reservations loader,
     * so its reservations are read again as well. A row that is gone is dropped from the map.
     * Use it where an earlier read of the same request may be stale — the booking write
     * pipeline re-reads under its employee locks. findById() keeps its cached semantics.
     */
    public function findByIdFresh(int $id): ?Booking
    {
        $row = $this->dataStore->get($this->table, $id);
        if ($row === null) {
            unset($this->identityMap[$id]);
            return null;
        }

        return $this->visible($this->hydrate($row));
    }

    /**
     * Locks the booking row and returns its latest committed state.
     * Call inside a transaction, before locking its payments. A failed lock throws.
     */
    public function lockById(int $id): ?Booking
    {
        $table = $this->dataStore->tableName($this->table);
        $rows  = $this->dataStore->rawQueryOrFail("SELECT * FROM `{$table}` WHERE id = %d FOR UPDATE", [$id]);
        if ($rows === []) {
            unset($this->identityMap[$id]);
            return null;
        }

        return $this->visible($this->hydrate($rows[0]));
    }

    /**
     * Pending bookings whose payment deadline has passed, oldest first.
     *
     * @return list<int>
     */
    public function findPaymentOverdueIds(string $nowGmt, int $limit): array
    {
        $table = $this->dataStore->tableName($this->table);
        $rows  = $this->dataStore->rawQuery(
            "SELECT id FROM `{$table}` WHERE status = %s AND payment_due_gmt < %s ORDER BY payment_due_gmt ASC, id ASC LIMIT %d",
            ['pending', $nowGmt, $limit],
        );

        return array_map(static fn (array $row): int => (int) $row['id'], $rows);
    }

    /**
     * The booking's stored coupon_usage_counted_id, read with FOR UPDATE.
     *
     * Must run inside the write transaction. Under REPEATABLE READ an entity loaded earlier in
     * the transaction carries its snapshot value; a locking read returns the latest committed
     * value, so a concurrent confirmation that already counted the coupon is seen. Null when
     * nothing was counted or the row does not exist.
     */
    public function lockCouponUsageCountedId(int $bookingId): ?int
    {
        $table = $this->dataStore->tableName($this->table);
        $rows  = $this->dataStore->rawQuery(
            "SELECT coupon_usage_counted_id FROM `{$table}` WHERE id = %d FOR UPDATE",
            [$bookingId],
        );

        $value = $rows[0]['coupon_usage_counted_id'] ?? null;

        return $value === null ? null : (int) $value;
    }

    public function findByUid(string $uid): ?Booking
    {
        $rows = $this->dataStore->query($this->table, ['uid' => $uid]);
        if (empty($rows)) {
            return null;
        }
        return $this->visible($this->hydrate($rows[0]));
    }

    /**
     * Batch-fetch bookings by a list of IDs.
     *
     * Returns a map of bookingId => Booking for IDs that exist in the DB.
     * Missing IDs are silently omitted. Used by ReservationBookingEmbedProvider.
     *
     * @param int[] $ids
     * @return array<int, Booking>
     */
    public function findByIds(array $ids): array
    {
        if (empty($ids)) {
            return [];
        }

        $scope = $this->currentScope();
        if ($scope === null) {
            $rows = $this->dataStore->query($this->table, ['id__in' => array_values($ids)]);
        } elseif ($scope->matchesNoBookings()) {
            return [];
        } else {
            $ph = implode(', ', array_fill(0, count($ids), '%d'));
            [$scopeSql, $scopeArgs] = $scope->bookingCondition($this->dataStore->tableName('minpin_reservations'));
            $rows = $this->dataStore->rawQuery(
                "SELECT * FROM `{$this->dataStore->tableName($this->table)}` WHERE id IN ({$ph}) AND {$scopeSql}",
                array_merge(array_map('intval', array_values($ids)), $scopeArgs),
            );
        }

        $result = [];
        foreach ($rows as $row) {
            $booking = $this->hydrate($row);
            if ($booking->getId() !== null) {
                $result[$booking->getId()] = $booking;
            }
        }
        return $result;
    }

    public function findAll(array $criteria = []): array
    {
        $scope = $this->scope();
        if ($scope?->matchesNoBookings()) {
            return [];
        }
        $criteria = $this->scopedCriteria($criteria, $scope);

        // The rawQuery path understands meta-keys (e.g. __reservation_subquery, __or from the API
        // filter builder) and cuts a page without reading the rows before it.
        if ($this->hasMetaKeys($criteria) || ($criteria['orderby'] ?? null) === self::ORDER_BY_VISIT || isset($criteria['per_page'])) {
            [$sql, $args] = $this->buildRestQuery('SELECT *', $this->withFoundIds($criteria));
            $rows = $this->dataStore->rawQuery($sql, $args);
            return array_map(fn (array $row): Booking => $this->hydrate($row), $rows);
        }

        $criteria = CollectionCriteria::normalize($criteria);
        $rows = $this->dataStore->query($this->table, $criteria);
        return array_map(fn (array $row): Booking => $this->hydrate($row), $rows);
    }

    /**
     * The next $limit bookings for an export, newest first, below the booking id $beforeId.
     *
     * Same criteria and scope as findAll(), with two differences. Portions are cut by id, not by
     * offset, so a booking created or deleted meanwhile neither repeats nor skips a row. A failed
     * statement throws: read as "no rows" it would end the file early and look complete.
     *
     * @param array<string, mixed> $criteria
     * @return Booking[]
     * @throws \RuntimeException when the statement fails
     */
    public function findExportPage(array $criteria, ?int $beforeId, int $limit): array
    {
        $scope = $this->scope();
        if ($scope?->matchesNoBookings()) {
            return [];
        }

        if ($beforeId !== null) {
            $criteria['id__lt'] = $beforeId;
        }
        $criteria = ['page' => 1, 'per_page' => $limit, 'orderby' => 'id', 'order' => 'desc'] + $criteria;

        [$sql, $args] = $this->buildRestQuery('SELECT *', $this->scopedCriteria($criteria, $scope));

        return array_map(
            fn (array $row): Booking => $this->hydrate($row),
            $this->dataStore->rawQueryOrFail($sql, $args),
        );
    }

    public function count(array $criteria = []): int
    {
        $scope = $this->scope();
        if ($scope?->matchesNoBookings()) {
            return 0;
        }
        $criteria = $this->scopedCriteria($criteria, $scope);

        // If any meta-key is present, use the rawQuery path.
        if ($this->hasMetaKeys($criteria)) {
            [$sql, $args] = $this->buildRestQuery('SELECT COUNT(*) AS cnt', $this->withFoundIds($criteria));
            $rows = $this->dataStore->rawQuery($sql, $args);
            return (int) ($rows[0]['cnt'] ?? 0);
        }

        $criteria = CollectionCriteria::normalize($criteria);
        unset($criteria['limit'], $criteria['offset'], $criteria['orderby']);
        return $this->dataStore->count($this->table, $criteria);
    }

    /**
     * Return true when the criteria array contains any __ meta-key that requires
     * the rawQuery path (reservation subquery, OR search clause, etc.).
     */
    private function hasMetaKeys(array $criteria): bool
    {
        foreach (array_keys($criteria) as $key) {
            if (str_starts_with((string) $key, '__')) {
                return true;
            }
        }
        return false;
    }

    /**
     * A search reads every booking, and a list needs it twice: for the page and for the total. When
     * it finds few bookings, their ids replace it in both.
     *
     * @param array<string, mixed> $criteria
     * @return array<string, mixed>
     */
    private function withFoundIds(array $criteria): array
    {
        // Under a restricted scope no query may read a booking out of scope, this one included.
        if (empty($criteria['__or']) || !is_array($criteria['__or']) || isset($criteria[self::SCOPE_KEY])) {
            return $criteria;
        }

        $search = serialize($criteria['__or']);
        if (($this->lastSearch[0] ?? null) !== $search) {
            $this->lastSearch = [$search, $this->searchIds($criteria['__or'])];
        }
        if ($this->lastSearch[1] !== null) {
            unset($criteria['__or']);
            $criteria['__ids'] = $this->lastSearch[1];
        }

        return $criteria;
    }

    /**
     * @param array<string, mixed> $or
     * @return list<int>|null null when there are more than SEARCH_IDS_LIMIT
     */
    private function searchIds(array $or): ?array
    {
        $bookings = $this->dataStore->tableName($this->table);
        $ids      = [];
        // One query for the booking's own columns and one for its customer: joined with OR, the
        // second could not use the index on customer_id.
        foreach ($this->searchParts($or) as [$parts, $args]) {
            if ($parts === []) {
                continue;
            }
            $rows = $this->dataStore->rawQuery(
                "SELECT `id` FROM `{$bookings}` WHERE " . implode(' OR ', $parts) . ' LIMIT %d',
                [...$args, self::SEARCH_IDS_LIMIT + 1],
            );
            foreach ($rows as $row) {
                $ids[(int) $row['id']] = true;
            }
            if (count($ids) > self::SEARCH_IDS_LIMIT) {
                return null;
            }
        }

        return array_keys($ids);
    }

    /**
     * Build a full SQL query for the REST path.
     *
     * Supports all criteria emitted by BookingFilterBuilder:
     *   - Scalar equality / suffix operators (passed via WpDataStore-compatible keys)
     *   - __reservation_subquery: emits id IN (SELECT DISTINCT booking_id FROM minpin_reservations WHERE ...)
     *   - __or: emits (col1 LIKE %s OR col2 LIKE %s OR ...) AND-joined to rest
     *   - __payment_status: the computed payment status is one of the list
     *   - page/per_page: translated to LIMIT/OFFSET (no LIMIT when per_page is absent)
     *   - orderby/order: ORDER BY clause
     *
     * All other __ keys are silently ignored (e.g. __post_filter_payment_status).
     *
     * @return array{string, array}
     */
    private function buildRestQuery(string $select, array $criteria): array
    {
        $bookings     = $this->dataStore->tableName($this->table);
        $reservations = $this->dataStore->tableName('minpin_reservations');
        $customers    = $this->dataStore->tableName('minpin_customers');

        $sql  = "{$select} FROM `{$bookings}`";
        $args = [];
        $conditions = [];

        // --- Booking-level scalar / suffix filters ---
        $skipKeys = ['page', 'per_page', 'orderby', 'order',
                     '__reservation_subquery', '__or',
                     '__post_filter_payment_status', self::SCOPE_KEY];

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
                    case '__not_in':
                        if (is_array($value) && !empty($value)) {
                            $ph = implode(', ', array_fill(0, count($value), '%s'));
                            $conditions[] = "`{$col}` NOT IN ({$ph})";
                            $args = array_merge($args, array_values($value));
                        }
                        break;
                    case '__like':
                        $conditions[] = "`{$col}` LIKE %s";
                        $args[]       = '%' . $value . '%';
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

            // plain equality
            if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', (string) $key)) {
                continue; // ignore unsafe keys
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

        // --- __or search clause, or the bookings it found ---
        if (!empty($criteria['__or']) && is_array($criteria['__or'])) {
            [[$own, $ownArgs], [$linked, $linkedArgs]] = $this->searchParts($criteria['__or']);
            if ([...$own, ...$linked] !== []) {
                $conditions[] = '(' . implode(' OR ', [...$own, ...$linked]) . ')';
                array_push($args, ...$ownArgs, ...$linkedArgs);
            }
        }
        if (isset($criteria['__ids'])) {
            $conditions[] = $criteria['__ids'] === []
                ? '1 = 0'
                : "`{$bookings}`.`id` IN (" . implode(', ', array_map('intval', $criteria['__ids'])) . ')';
        }

        if (isset($criteria['__payment_status'])) {
            [$paymentSql, $paymentArgs] = $this->paymentStatusCondition($criteria['__payment_status']);
            $conditions[] = $paymentSql;
            array_push($args, ...$paymentArgs);
        }

        // --- __reservation_subquery ---
        $isPage    = stripos($select, 'COUNT') === false;
        $byVisit   = $isPage && ($criteria['orderby'] ?? null) === self::ORDER_BY_VISIT;
        $visitTime = '`first_visit_gmt`';
        $sub       = $criteria['__reservation_subquery'] ?? null;
        if (is_array($sub) && array_keys(array_filter($sub)) === ['start_gmt__lte']) {
            // A visit up to a moment means the first one is: no need to read the visits.
            $conditions[] = '`first_visit_gmt` <= %s';
            $args[]       = $sub['start_gmt__lte'];
        } elseif (is_array($sub)) {
            $subCond = [];
            $subArgs = [];
            foreach (['employee_id', 'service_id', 'location_id'] as $column) {
                if (!empty($sub[$column])) {
                    $subCond[] = "{$column} = %d";
                    $subArgs[] = (int) $sub[$column];
                }
            }
            if (!empty($sub['start_gmt__gte'])) {
                $subCond[] = 'start_gmt >= %s';
                $subArgs[] = $sub['start_gmt__gte'];
            }
            if (!empty($sub['start_gmt__lte'])) {
                $subCond[] = 'start_gmt <= %s';
                $subArgs[] = $sub['start_gmt__lte'];
            }

            if ($subCond !== [] && $byVisit) {
                // A booking may hold several visits: the one the list was asked for decides its place.
                $sql .= " JOIN (SELECT booking_id, MIN(start_gmt) AS visit_start FROM `{$reservations}` WHERE "
                    . implode(' AND ', $subCond) . " GROUP BY booking_id) v ON v.booking_id = `{$bookings}`.`id`";
                $args      = [...$subArgs, ...$args];
                $visitTime = 'v.visit_start';
            } elseif ($subCond !== []) {
                $conditions[] = "id IN (SELECT DISTINCT booking_id FROM `{$reservations}` WHERE " . implode(' AND ', $subCond) . ')';
                $args = array_merge($args, $subArgs);
            }
        }

        // --- staff scope (capability spec D5, §5.1) — its own parenthesised group, AND-ed ---
        if (($criteria[self::SCOPE_KEY] ?? null) instanceof BookingScope) {
            [$scopeSql, $scopeArgs] = $criteria[self::SCOPE_KEY]->bookingCondition($reservations);
            $conditions[] = $scopeSql;
            $args = array_merge($args, $scopeArgs);
        }

        // Build WHERE
        if (!empty($conditions)) {
            $sql .= ' WHERE ' . implode(' AND ', $conditions);
        }

        // ORDER BY (only for SELECT * — not COUNT)
        if ($isPage) {
            $allowedOrderby = ['id', 'status', 'total', 'date_created_gmt', 'created_at', 'updated_at'];
            $orderby = $criteria['orderby'] ?? 'id';
            $order   = strtoupper($criteria['order'] ?? 'DESC');
            if (!in_array($order, ['ASC', 'DESC'], true)) {
                $order = 'DESC';
            }
            $by = $byVisit ? $visitTime : (in_array($orderby, $allowedOrderby, true) ? "`{$orderby}`" : '`id`');
            // id keeps equal bookings in the same order on every page.
            $sql .= " ORDER BY {$by} {$order}" . ($by === '`id`' ? '' : ", `id` {$order}");

            // LIMIT / OFFSET only when the caller asked for a page — the same meaning as the
            // DataStore path (CollectionCriteria::normalize()). An unconditional default of 10
            // silently truncated every caller that passes no per_page (capability spec D5).
            if (isset($criteria['per_page'])) {
                $perPage = max(1, (int) $criteria['per_page']);
                $page    = max(1, (int) ($criteria['page'] ?? 1));
                // The page is cut from an index alone, so a far one does not read the rows it skips.
                $sql = "SELECT b.* FROM (SELECT `{$bookings}`.`id`, {$by} AS place " . substr($sql, strlen($select) + 1)
                    . " LIMIT %d OFFSET %d) page JOIN `{$bookings}` b ON b.id = page.id ORDER BY page.place {$order}, b.id {$order}";
                $args[] = $perPage;
                $args[] = ($page - 1) * $perPage;
            }
        }

        return [$sql, $args];
    }

    /**
     * Bookings by their payment status: the rules of PaymentAggregationService::resolveStatusFromTotal()
     * in SQL, so that a page and its total are cut from all bookings. A free booking nobody paid for
     * has nothing to pay, so it is not among the unpaid.
     *
     * @param list<string> $wanted
     * @return array{0: string, 1: list<string>}
     */
    private function paymentStatusCondition(array $wanted): array
    {
        // Bookings nobody paid for have no payment to be found by: they are all but the others.
        $unpaid = in_array('unpaid', $wanted, true);
        $found  = $unpaid ? array_values(array_diff(['partial', 'paid', 'partially_refunded', 'refunded'], $wanted)) : array_values($wanted);
        $bookings = $this->dataStore->tableName($this->table);
        $sql  = "SELECT p.id FROM (SELECT module_booking_id AS id, ROUND(SUM(amount), 2) AS amount FROM `{$this->dataStore->tableName('minpin_payments')}`"
            . " WHERE module_type = 'appointment' AND status = 'completed' GROUP BY module_booking_id) p";
        $owed = $wanted === ['unpaid'] ? "`{$bookings}`.`total` + 0 <> 0" : "(`{$bookings}`.`total` + 0 <> 0 OR `{$bookings}`.`id` IN ({$sql} WHERE p.amount <> 0))";
        if ($found === []) {
            return [$unpaid ? $owed : '1 = 0', []];
        }

        $args = [];
        if ($wanted === ['unpaid']) {
            $sql .= ' WHERE p.amount <> 0'; // whatever they paid, without the totals and the refunds
        } else {
            $refunded = 'ROUND(COALESCE(r.amount, 0), 2)';
            $sql .= " JOIN `{$bookings}` t ON t.id = p.id"
                . " LEFT JOIN (SELECT booking_id, SUM(amount) AS amount FROM `{$this->dataStore->tableName('minpin_refunds')}`"
                . " WHERE status = 'completed' GROUP BY booking_id) r ON r.booking_id = p.id"
                . " WHERE CASE WHEN p.amount = 0 THEN 'unpaid' WHEN {$refunded} >= p.amount THEN 'refunded' WHEN {$refunded} > 0 THEN 'partially_refunded'"
                . " WHEN p.amount >= t.total + 0 THEN 'paid' ELSE 'partial' END IN (" . implode(', ', array_fill(0, count($found), '%s')) . ')';
            $args = $found;
        }

        return ["`{$bookings}`.`id` " . ($unpaid ? 'NOT IN' : 'IN') . " ({$sql})" . ($unpaid ? " AND {$owed}" : ''), $args];
    }

    /**
     * The arms of an `__or` search: those over the booking's own columns, and those over its customer.
     *
     * @param array<string, mixed> $or
     * @return array{0: array{0: list<string>, 1: list<string>}, 1: array{0: list<string>, 1: list<string>}}
     */
    private function searchParts(array $or): array
    {
        // esc_like() is a wpdb method, not a global WordPress function. Every
        // search arm escapes it so a user's "%" or "_" is matched literally.
        global $wpdb;
        $customers = $this->dataStore->tableName('minpin_customers');
        $own       = [[], []];
        $linked    = [[], []];
        foreach ($or as $key => $value) {
            // Two sentinels, not real columns: they match the *linked* customer record
            // (minpin_customers), so search still finds bookings whose own customer_name/email
            // snapshot is blank (see BookingFilterBuilder::fromRequest()). The second one is for
            // a viewer without the PII capability: names only.
            if ($key === '__customer_search' || $key === '__customer_name_search') {
                if (is_string($value) && $value !== '') {
                    $matches = ['`first_name` LIKE %s', '`last_name` LIKE %s', "CONCAT(`first_name`, ' ', `last_name`) LIKE %s"];
                    if ($key === '__customer_search') {
                        $matches[] = '`email` LIKE %s';
                    }
                    $linked[0][] = "`customer_id` IN (SELECT `id` FROM `{$customers}` WHERE " . implode(' OR ', $matches) . ')';
                    array_push($linked[1], ...array_fill(0, count($matches), '%' . $wpdb->esc_like($value) . '%'));
                }
                continue;
            }

            if (preg_match('/^([a-zA-Z_][a-zA-Z0-9_]*?)(?:__like)?$/', (string) $key, $m)) {
                $own[0][] = "`{$m[1]}` LIKE %s";
                $own[1][] = '%' . $wpdb->esc_like((string) $value) . '%';
            }
        }

        return [$own, $linked];
    }

    /**
     * Bulk-fetch booking totals for a list of booking IDs.
     *
     * Issues a single SQL: SELECT id, total FROM minpin_bookings WHERE id IN (...)
     * Designed for use by PaymentAggregationService::aggregateMany() to eliminate
     * the N+1 booking-total lookup pattern.
     *
     * @param int[] $ids
     * @return array<int, string>  Map of bookingId → total as decimal string (e.g. "75.00")
     */
    public function findTotalsByIds(array $ids): array
    {
        if (empty($ids)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        $table = $this->dataStore->tableName($this->table);
        $sql   = "SELECT id, total FROM `{$table}` WHERE id IN ({$placeholders})";

        $rows = $this->dataStore->rawQuery($sql, array_values($ids));

        $result = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            // Keep money as decimal strings end-to-end — no float cast (precision hazard on large values).
            // bcadd(x, '0', 2) normalizes the scale to 2 while staying in string space.
            $result[$id] = bcadd((string) ($row['total'] ?? '0'), '0', 2);
        }

        return $result;
    }

    /**
     * One page of the bookings of these customers, for their own account page.
     *
     * Upcoming: an active status and a visit that is not over; the nearest visit first.
     * Otherwise: everything else but drafts, the latest visit first.
     *
     * @param int[]  $customerIds
     * @param string $nowUtc      'Y-m-d H:i:s'
     * @return Booking[]
     */
    public function findForCustomers(array $customerIds, bool $upcoming, string $nowUtc, int $limit, int $offset): array
    {
        if ($customerIds === []) {
            return [];
        }

        [$sql, $args] = $this->buildCustomerQuery('b.*', $customerIds, $upcoming, $nowUtc);
        $sql .= $upcoming ? ' ORDER BY v.next_start ASC, b.id ASC' : ' ORDER BY v.last_end DESC, b.id DESC';
        $sql .= ' LIMIT %d OFFSET %d';
        array_push($args, $limit, $offset);

        return array_map(fn (array $row): Booking => $this->hydrate($row), $this->dataStore->rawQuery($sql, $args));
    }

    /** @param int[] $customerIds */
    public function countForCustomers(array $customerIds, bool $upcoming, string $nowUtc): int
    {
        if ($customerIds === []) {
            return 0;
        }

        [$sql, $args] = $this->buildCustomerQuery('COUNT(*) AS cnt', $customerIds, $upcoming, $nowUtc);

        return (int) ($this->dataStore->rawQuery($sql, $args)[0]['cnt'] ?? 0);
    }

    /**
     * @param int[] $customerIds Not empty.
     * @return array{string, list<int|string>}
     */
    private function buildCustomerQuery(string $select, array $customerIds, bool $upcoming, string $nowUtc): array
    {
        $bookings     = $this->dataStore->tableName($this->table);
        $reservations = $this->dataStore->tableName('minpin_reservations');
        $customerIds  = array_values(array_map('intval', $customerIds));
        $active       = array_map(static fn (BookingStatus $s): string => $s->value, BookingStatus::activeStatuses());
        $idMarks      = implode(', ', array_fill(0, count($customerIds), '%d'));
        $activeMarks  = implode(', ', array_fill(0, count($active), '%s'));

        $sql = "SELECT {$select} FROM `{$bookings}` b
            LEFT JOIN (
                SELECT booking_id, MAX(end_utc) AS last_end, MIN(CASE WHEN end_utc > %s THEN start_utc END) AS next_start
                FROM `{$reservations}`
                WHERE booking_id IN (SELECT id FROM `{$bookings}` WHERE customer_id IN ({$idMarks}))
                GROUP BY booking_id
            ) v ON v.booking_id = b.id
            WHERE b.customer_id IN ({$idMarks}) AND ";
        $sql .= $upcoming
            ? "b.status IN ({$activeMarks}) AND v.next_start IS NOT NULL"
            : "b.status <> 'draft' AND (b.status NOT IN ({$activeMarks}) OR v.next_start IS NULL)";

        return [$sql, [$nowUtc, ...$customerIds, ...$customerIds, ...$active]];
    }

    private const ADMIN_ORDER_COLUMNS = ['id', 'status', 'total', 'created_at', 'updated_at'];

    /** @return Booking[] */
    public function findAllForAdmin(array $params = []): array
    {
        [$sql, $args] = $this->buildAdminQuery('SELECT *', $params);

        $orderby = $params['orderby'] ?? 'created_at';
        $order = strtoupper($params['order'] ?? 'DESC');
        if (!in_array($orderby, self::ADMIN_ORDER_COLUMNS, true)) {
            $orderby = 'created_at';
        }
        if (!in_array($order, ['ASC', 'DESC'], true)) {
            $order = 'DESC';
        }
        $sql .= " ORDER BY {$orderby} {$order}";

        if (isset($params['limit'])) {
            $sql .= ' LIMIT %d';
            $args[] = (int) $params['limit'];
            if (isset($params['offset'])) {
                $sql .= ' OFFSET %d';
                $args[] = (int) $params['offset'];
            }
        }

        $rows = $this->dataStore->rawQuery($sql, $args);
        return array_map(fn (array $row): Booking => $this->hydrate($row), $rows);
    }

    public function countForAdmin(array $params = []): int
    {
        [$sql, $args] = $this->buildAdminQuery('SELECT COUNT(*) AS cnt', $params);
        $rows = $this->dataStore->rawQuery($sql, $args);
        return (int) ($rows[0]['cnt'] ?? 0);
    }

    /** @return array{string, array} */
    private function buildAdminQuery(string $select, array $params): array
    {
        $bookings = $this->dataStore->tableName($this->table);
        $reservations = $this->dataStore->tableName('minpin_reservations');

        $sql = "{$select} FROM `{$bookings}` WHERE status != 'draft'";
        $args = [];

        // Booking-level filters
        if (!empty($params['status'])) {
            $sql .= ' AND status = %s';
            $args[] = $params['status'];
        }

        if (!empty($params['customer_id'])) {
            $sql .= ' AND customer_id = %d';
            $args[] = (int) $params['customer_id'];
        }

        if (!empty($params['search'])) {
            $sql .= ' AND (customer_name LIKE %s OR customer_email LIKE %s OR customer_phone LIKE %s)';
            $like = '%' . $params['search'] . '%';
            $args[] = $like;
            $args[] = $like;
            $args[] = $like;
        }

        // Reservation-level filters via subquery
        $subWhere = [];
        $subArgs = [];

        if (!empty($params['service_id'])) {
            $subWhere[] = 'service_id = %d';
            $subArgs[] = (int) $params['service_id'];
        }
        if (!empty($params['employee_id'])) {
            $subWhere[] = 'employee_id = %d';
            $subArgs[] = (int) $params['employee_id'];
        }
        if (!empty($params['location_id'])) {
            $subWhere[] = 'location_id = %d';
            $subArgs[] = (int) $params['location_id'];
        }
        if (!empty($params['date_from'])) {
            $subWhere[] = 'start_local >= %s';
            $subArgs[] = $params['date_from'] . ' 00:00:00';
        }
        if (!empty($params['date_to'])) {
            $subWhere[] = 'start_local < %s';
            $subArgs[] = $params['date_to'] . ' 23:59:59';
        }

        if (!empty($subWhere)) {
            $sql .= " AND id IN (SELECT DISTINCT booking_id FROM `{$reservations}` WHERE " . implode(' AND ', $subWhere) . ')';
            $args = array_merge($args, $subArgs);
        }

        // Scoped like every other read (capability spec D5,
        // decision 8 of the M4–M5 plan). Deny-all emits `1 = 0`, never a dropped clause.
        $scope = $this->currentScope();
        if ($scope !== null) {
            [$scopeSql, $scopeArgs] = $scope->bookingCondition($reservations);
            $sql .= ' AND ' . $scopeSql;
            $args = array_merge($args, $scopeArgs);
        }

        return [$sql, $args];
    }

    /**
     * Persist a booking entity.
     *
     * @param bool $suppressEvents When true, domain events are NOT dispatched.
     *                             Pass true when calling from inside an open DB transaction
     *                             so events only fire after the TX has committed.
     */
    public function save(EntityInterface $entity, bool $suppressEvents = false): void
    {
        /** @var Booking $entity */
        if ($entity->isNew()) {
            $data = $entity->toArray();
            unset($data['id'], $data['created_at'], $data['updated_at']);

            $id = $this->dataStore->insert($this->table, $data);
            $entity->setId($id);

            if (!$suppressEvents) {
                $event = new \stdClass();
                $event->booking = $entity;
                $this->eventDispatcher->dispatch('booking.created', $event);
            }
        } elseif ($entity->hasChanges()) {
            if (in_array($entity->getStatus(), [BookingStatus::Cancelled, BookingStatus::Failed], true)) {
                $this->giveCouponBack($entity);
            }
            $changes = $entity->getChangedValues();

            $this->dataStore->update(
                $this->table,
                $changes,
                ['id' => $entity->getId()],
            );

            if (!$suppressEvents) {
                $event = new \stdClass();
                $event->booking = $entity;
                $this->eventDispatcher->dispatch('booking.updated', $event);
            }
        }

        $entity->markClean();
        if ($entity->getId() !== null) {
            $this->identityMap[$entity->getId()] = $entity;
        }
    }

    /**
     * Delete a booking entity.
     *
     * @param bool $suppressEvents When true, the booking.deleted event is NOT dispatched
     *                             immediately. Pass true when calling from inside an open
     *                             DB transaction so events only fire after the TX commits.
     */
    public function delete(EntityInterface $entity, bool $suppressEvents = false): void
    {
        /** @var Booking $entity */
        if ($entity->getStatus()->isActive()) {
            $this->giveCouponBack($entity);
        }
        $this->dataStore->delete($this->table, ['id' => $entity->getId()]);

        if (!$suppressEvents) {
            $event = new \stdClass();
            $event->booking = $entity;
            $this->eventDispatcher->dispatch('booking.deleted', $event);
        }

        if ($entity->getId() !== null) {
            unset($this->identityMap[$entity->getId()]);
        }
    }

    /**
     * The use of the coupon this booking has counted may be taken by somebody else again. Whoever
     * ends a booking saves it here, so every way to cancel gives the coupon back.
     *
     * The booking row decides, not the entity: of two cancellations at once only one finds the
     * coupon still counted. The order of locks is the usual one: booking, then coupon (D17).
     */
    public function giveCouponBack(Booking $booking): void
    {
        $couponId = $booking->getCouponUsageCountedId();
        if ($couponId === null || $booking->getId() === null) {
            return;
        }
        $given = $this->dataStore->update(
            $this->table,
            ['coupon_usage_counted_id' => null],
            ['id' => $booking->getId(), 'coupon_usage_counted_id' => $couponId],
        );
        if ($given > 0) {
            $this->dataStore->rawQueryOrFail(
                "UPDATE `{$this->dataStore->tableName('minpin_coupons')}` SET usage_count = usage_count - 1 WHERE id = %d AND usage_count > 0",
                [$couponId],
            );
        }
        $booking->setCouponUsageCountedId(null);
    }

    private function hydrate(array $row): Booking
    {
        $entity = Booking::fromRow($row, $this->currency);
        if ($entity->getId() !== null) {
            $this->identityMap[$entity->getId()] = $entity;
            $entity->setReservationsLoader(
                fn () => $this->reservationRepo->findAllByBooking($entity->getId())
            );
        }
        return $entity;
    }
}
