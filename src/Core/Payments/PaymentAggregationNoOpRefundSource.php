<?php

declare(strict_types=1);

namespace MinPin\Core\Payments;

/**
 * Default no-op refund source for M3 era.
 *
 * Returns empty arrays — all refund amounts reported as zero. This is correct
 * pre-M9 because the minpin_refunds table exists but is not yet populated
 * by real refund operations. M9 will swap this with a RefundRepository-backed
 * implementation via the DI container.
 */
final class PaymentAggregationNoOpRefundSource implements PaymentAggregationRefundSource
{
    public function getRefundAmounts(int $bookingId, string $moduleType): array
    {
        return [];
    }

    /**
     * @param int[]  $bookingIds
     * @param string $moduleType
     * @return array<int, string[]>
     */
    public function getBulkRefundAmounts(array $bookingIds, string $moduleType): array
    {
        // No-op: all bookings have zero refunds in M3 era
        return [];
    }
}
