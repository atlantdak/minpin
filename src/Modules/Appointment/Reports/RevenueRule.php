<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Reports;

/**
 * What counts as revenue, and of which day. Every amount in the analytics comes from lines().
 *
 * Today it is the rule of the Overview (OverviewReportService::revenue()): the completed payments
 * of a booking less its completed refunds, all on the day the booking was made.
 *
 * To count money on the day it moved, change the two constants below to
 *   COALESCE(p.date_processed_gmt, p.date_created_gmt)
 *   COALESCE(f.date_completed_gmt, f.date_created_gmt)
 * and the sentence in definition().
 */
final class RevenueRule
{
    private const PAID_ON     = 'b.date_created_gmt';
    private const REFUNDED_ON = 'b.date_created_gmt';

    public static function definition(): string
    {
        return __('Completed payments less refunds. All the money of a booking counts on the day the booking was made, not on the day it was paid.', 'minpin');
    }

    /**
     * One row for every payment and every refund: booking_id, payment_id, gateway, currency,
     * received, refunded, counted_on.
     *
     * @param array{bookings: string, payments: string, refunds: string} $tables
     * @param list<string> $statuses booking statuses. All of them are named even when none is
     *     chosen: the index on bookings starts with the status.
     * @return array{0: string, 1: list<string>}
     */
    public static function lines(array $tables, array $statuses, string $fromGmt, string $untilGmt): array
    {
        $marks = implode(', ', array_fill(0, count($statuses), '%s'));
        $part  = static fn (string $amounts, string $join, string $on): string =>
            "SELECT b.id AS booking_id, p.id AS payment_id, p.gateway, {$amounts}, {$on} AS counted_on
             FROM `{$tables['bookings']}` b {$join}
             WHERE b.status IN ({$marks}) AND {$on} >= %s AND {$on} < %s";
        $paid = $part(
            'p.currency, p.amount AS received, 0 AS refunded',
            "JOIN `{$tables['payments']}` p ON p.module_type = 'appointment' AND p.module_booking_id = b.id AND p.status = 'completed'",
            self::PAID_ON,
        );
        $refunded = $part(
            'f.currency, 0 AS received, f.amount AS refunded',
            "JOIN `{$tables['refunds']}` f ON f.booking_id = b.id AND f.status = 'completed'
             JOIN `{$tables['payments']}` p ON p.id = f.payment_id AND p.module_type = 'appointment'",
            self::REFUNDED_ON,
        );
        $args = [...$statuses, $fromGmt, $untilGmt];

        return ["{$paid} UNION ALL {$refunded}", [...$args, ...$args]];
    }
}
