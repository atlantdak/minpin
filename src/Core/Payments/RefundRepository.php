<?php

declare(strict_types=1);

namespace MinPin\Core\Payments;

use MinPin\Core\Contracts\DataStoreInterface;

/**
 * Repository for the minpin_refunds table.
 *
 * M8 added read-only methods; M9 adds full CRUD:
 *   save(Refund)         — INSERT or UPDATE
 *   findById(int)        — fetch single refund
 *   findByPaymentId(int) — fetch all refunds for a payment
 *   findAll(array)       — filtered list (payment_id, booking_id, status, created_by)
 *   count(array)         — count matching rows
 *
 * Read-only aggregation methods:
 *   findByBookingId(int)          — all completed refunds for a booking
 *   findByBookingIds(int[])       — batch fetch keyed by booking_id
 *   getBulkRefundAmounts(int[])   — amounts only (lightweight bulk path)
 *
 * Only rows with status = 'completed' are included in amount aggregation —
 * pending / failed refunds do not reduce net-paid.
 *
 * @see \MinPin\Core\Schema\Tables\RefundsTableSchema
 * @see \MinPin\Core\Payments\PaymentAggregationRefundSource  (interface)
 * @see \MinPin\Core\Payments\Refund  (entity)
 */
class RefundRepository
{
    private const TABLE = 'minpin_refunds';

    /**
     * Only completed refunds count toward total_refunded in aggregation.
     *
     * B7: Pending refunds must NOT count — a gateway refund is uncertain until
     * the gateway fires the refund_completed webhook and PaymentService promotes
     * the row to status='completed'. Counting pending rows would over-report
     * total_refunded and could incorrectly trigger booking auto-transitions.
     */
    private const ACTIVE_STATUSES = ['completed'];

    public function __construct(
        private readonly DataStoreInterface $dataStore,
    ) {}

    /**
     * Return all active refund rows for a single booking.
     *
     * @param int $bookingId
     * @return array<int, array<string, mixed>>  Raw rows from minpin_refunds.
     */
    public function findByBookingId(int $bookingId): array
    {
        $table = $this->dataStore->tableName(self::TABLE);
        $placeholders = implode(',', array_fill(0, count(self::ACTIVE_STATUSES), '%s'));

        $sql = "SELECT * FROM `{$table}` WHERE booking_id = %d AND status IN ({$placeholders})";
        $args = array_merge([$bookingId], self::ACTIVE_STATUSES);

        return $this->dataStore->rawQuery($sql, $args);
    }

    /**
     * Batch-fetch active refund rows for multiple bookings.
     *
     * Returns a map keyed by booking_id → list of raw rows.
     * Missing booking IDs are omitted (no row → no refunds).
     *
     * @param int[] $bookingIds
     * @return array<int, array<int, array<string, mixed>>>
     */
    public function findByBookingIds(array $bookingIds): array
    {
        if (empty($bookingIds)) {
            return [];
        }

        $table = $this->dataStore->tableName(self::TABLE);
        $idPlaceholders     = implode(',', array_fill(0, count($bookingIds), '%d'));
        $statusPlaceholders = implode(',', array_fill(0, count(self::ACTIVE_STATUSES), '%s'));

        $sql  = "SELECT * FROM `{$table}` WHERE booking_id IN ({$idPlaceholders}) AND status IN ({$statusPlaceholders})";
        $args = array_merge(array_map('intval', $bookingIds), self::ACTIVE_STATUSES);

        $rows = $this->dataStore->rawQuery($sql, $args);

        $result = [];
        foreach ($rows as $row) {
            $id = (int) $row['booking_id'];
            $result[$id][] = $row;
        }

        return $result;
    }

    /**
     * Bulk-fetch refund amounts (decimal strings) keyed by booking_id.
     *
     * Lightweight alternative to findByBookingIds() when only amounts are needed
     * (avoids hydrating full rows). Used by PaymentAggregationRefundSource::getBulkRefundAmounts().
     *
     * @param int[] $bookingIds
     * @return array<int, string[]>  booking_id → ['25.00', '10.00', ...]
     */
    public function getBulkRefundAmounts(array $bookingIds): array
    {
        if (empty($bookingIds)) {
            return [];
        }

        $table = $this->dataStore->tableName(self::TABLE);
        $idPlaceholders     = implode(',', array_fill(0, count($bookingIds), '%d'));
        $statusPlaceholders = implode(',', array_fill(0, count(self::ACTIVE_STATUSES), '%s'));

        $sql  = "SELECT booking_id, amount FROM `{$table}` WHERE booking_id IN ({$idPlaceholders}) AND status IN ({$statusPlaceholders})";
        $args = array_merge(array_map('intval', $bookingIds), self::ACTIVE_STATUSES);

        $rows = $this->dataStore->rawQuery($sql, $args);

        $result = [];
        foreach ($rows as $row) {
            $id = (int) $row['booking_id'];
            $result[$id][] = (string) $row['amount'];
        }

        return $result;
    }

    // -----------------------------------------------------------------------
    // M9 CRUD — write methods
    // -----------------------------------------------------------------------

    /**
     * Persist a Refund entity (INSERT on new, UPDATE on existing).
     *
     * After save, the entity's id is set and it is marked clean.
     */
    public function save(Refund $refund): void
    {
        if ($refund->isNew()) {
            $data = $refund->toArray();
            unset($data['id']);
            // Set date_created_gmt if not already set
            if (empty($data['date_created_gmt'])) {
                $data['date_created_gmt'] = gmdate('Y-m-d H:i:s');
            }
            $id = $this->dataStore->insert(self::TABLE, $data);
            $refund->setId($id);
        } elseif ($refund->hasChanges()) {
            $this->dataStore->update(
                self::TABLE,
                $refund->getChangedValues(),
                ['id' => $refund->getId()],
            );
        }

        $refund->markClean();
    }

    /**
     * Fetch a single refund by primary key. Returns null if not found.
     */
    public function findById(int $id): ?Refund
    {
        $row = $this->dataStore->get(self::TABLE, $id);
        if ($row === null) {
            return null;
        }
        return Refund::fromRow($row);
    }

    /**
     * Fetch all refunds for a given payment (all statuses).
     *
     * @return Refund[]
     */
    public function findByPaymentId(int $paymentId): array
    {
        $rows = $this->dataStore->query(self::TABLE, ['payment_id' => $paymentId]);
        return array_map(static fn (array $r): Refund => Refund::fromRow($r), $rows);
    }

    /**
     * Filtered list of refunds.
     *
     * Accepted criteria keys: payment_id, booking_id, status, created_by,
     * orderby, limit, offset, page, per_page.
     *
     * @param array<string, mixed> $criteria
     * @return Refund[]
     */
    public function findAll(array $criteria = []): array
    {
        $rows = $this->dataStore->query(self::TABLE, $criteria);
        return array_map(static fn (array $r): Refund => Refund::fromRow($r), $rows);
    }

    /**
     * Whether the visit stays when everything paid has gone back. The last refund decides, also when
     * the gateway confirms it, or an earlier one, much later.
     */
    public function lastKeepsBooking(int $bookingId): bool
    {
        $refunds = $this->findAll(['booking_id' => $bookingId, 'status' => ['completed', 'pending'], 'orderby' => 'id DESC', 'limit' => 1]);

        return $refunds !== [] && $refunds[0]->keepsBooking();
    }

    /**
     * Count matching refunds.
     *
     * @param array<string, mixed> $criteria
     */
    public function count(array $criteria = []): int
    {
        return $this->dataStore->count(self::TABLE, $criteria);
    }

    /**
     * Return sum of amounts for a given payment (completed + pending refunds).
     *
     * Used by RefundIssuanceService to compute available refundable balance.
     * Includes 'pending' refunds to prevent over-refund during issuance.
     *
     * @param int      $paymentId
     * @param string[] $statuses  Statuses to include (default: completed + pending)
     * @return string  Decimal string (e.g. '50.00')
     */
    public function sumAmountByPaymentId(int $paymentId, array $statuses = ['completed', 'pending']): string
    {
        $table = $this->dataStore->tableName(self::TABLE);
        $statusPlaceholders = implode(',', array_fill(0, count($statuses), '%s'));

        $sql  = "SELECT COALESCE(SUM(amount), 0) as total FROM `{$table}` WHERE payment_id = %d AND status IN ({$statusPlaceholders})";
        $args = array_merge([$paymentId], $statuses);

        $rows = $this->dataStore->rawQuery($sql, $args);
        return (string) ($rows[0]['total'] ?? '0');
    }
}
