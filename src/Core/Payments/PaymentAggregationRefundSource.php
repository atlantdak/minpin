<?php

declare(strict_types=1);

namespace MinPin\Core\Payments;

/**
 * Abstracts the refund data source used by PaymentAggregationService.
 *
 * The no-op implementation returns empty arrays (M3 era, before minpin_refunds
 * is populated). M9 will provide a RefundRepository-backed implementation.
 */
interface PaymentAggregationRefundSource
{
    /**
     * Return all refund amounts (as decimal strings) for the given booking.
     *
     * @param int    $bookingId
     * @param string $moduleType  e.g. 'appointment'
     * @return string[]  Each element is a decimal amount string (e.g. '25.00')
     */
    public function getRefundAmounts(int $bookingId, string $moduleType): array;

    /**
     * Bulk version of getRefundAmounts() for aggregateMany() to avoid N+1.
     *
     * @param int[]  $bookingIds
     * @param string $moduleType
     * @return array<int, string[]>  Keyed by booking_id → list of amount strings
     */
    public function getBulkRefundAmounts(array $bookingIds, string $moduleType): array;
}
