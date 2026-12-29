<?php

declare(strict_types=1);

namespace MinPin\Core\Payments;

/**
 * Real RefundRepository-backed implementation of PaymentAggregationRefundSource.
 *
 * Replaces PaymentAggregationNoOpRefundSource starting in M8.
 * Reads from minpin_refunds table via RefundRepository — only rows with
 * status = 'completed' are counted (B7: pending refunds excluded from aggregation).
 *
 * The $moduleType parameter is accepted for API symmetry but currently unused —
 * minpin_refunds is keyed by booking_id (not module_type); all refund rows for
 * a booking are returned regardless of module. Multi-module isolation (if ever
 * needed) can be added in a future migration.
 *
 * @see \MinPin\Core\Payments\PaymentAggregationRefundSource  (interface)
 * @see \MinPin\Core\Payments\RefundRepository                (data source)
 */
final class RefundRepositoryRefundSource implements PaymentAggregationRefundSource
{
    public function __construct(
        private readonly RefundRepository $refundRepository,
    ) {}

    /**
     * Return refund amounts for a single booking.
     *
     * @param int    $bookingId
     * @param string $moduleType  Accepted for interface symmetry; currently unused.
     * @return string[]  Decimal amount strings (e.g. '25.00').
     */
    public function getRefundAmounts(int $bookingId, string $moduleType): array
    {
        $rows = $this->refundRepository->findByBookingId($bookingId);
        return array_map(static fn (array $row): string => (string) $row['amount'], $rows);
    }

    /**
     * Bulk version — one DB query for all bookings.
     *
     * @param int[]  $bookingIds
     * @param string $moduleType  Accepted for interface symmetry; currently unused.
     * @return array<int, string[]>  booking_id → list of decimal amount strings.
     */
    public function getBulkRefundAmounts(array $bookingIds, string $moduleType): array
    {
        return $this->refundRepository->getBulkRefundAmounts($bookingIds);
    }
}
