<?php

declare(strict_types=1);

namespace MinPin\Core\Payments;

/**
 * Read-only aggregated payment status for a single booking.
 *
 * All monetary values are decimal strings with exactly 2 decimal places,
 * computed via bcmath (scale=2) — never floats.
 *
 * Status vocabulary:
 *   unpaid             — no completed payments at all
 *   partial            — some completed payments, total < booking total
 *   paid               — completed payments cover the full booking total
 *   partially_refunded — paid, some refunds issued but total > 0 net
 *   refunded           — all paid amounts refunded (net = 0)
 */
final class PaymentStatusAggregate
{
    /**
     * @param string $status          One of: unpaid|partial|paid|partially_refunded|refunded
     * @param string $totalPaid       Sum of completed-payment amounts (decimal string, scale=2)
     * @param string $totalRefunded   Sum of issued refund amounts (decimal string, scale=2)
     * @param string $netPaid         totalPaid − totalRefunded (decimal string, scale=2)
     * @param string $totalHeld       Held on cards and not taken: never a part of the sums above
     */
    public function __construct(
        public readonly string $status,
        public readonly string $totalPaid,
        public readonly string $totalRefunded,
        public readonly string $netPaid,
        public readonly string $totalHeld = '0.00',
    ) {}
}
