<?php

declare(strict_types=1);

namespace MinPin\Core\Customers;

use MinPin\Core\Contracts\DataStoreInterface;
use MinPin\Core\Payments\PaymentAggregationService;

/**
 * Booking counters of customers for the admin customer screens (spec F47).
 *
 * Two batched reads for any number of customers, never one per customer:
 *  1. one SELECT over minpin_bookings for every requested customer id, drafts excluded;
 *  2. one PaymentAggregationService::aggregateMany() over the booking ids found
 *     (skipped when there are none).
 *
 *  total_bookings   — bookings with that customer_id and status ≠ draft
 *  last_booking_gmt — latest date_created_gmt of those bookings as "Y-m-d\TH:i:s\Z", or null
 *  total_spent      — sum of netPaid (completed payments minus completed refunds), 2 decimals
 */
final class CustomerStatsService
{
    private const BOOKINGS_TABLE = 'minpin_bookings';
    private const DRAFT_STATUS   = 'draft';
    private const SCALE          = 2;

    public function __construct(
        private readonly DataStoreInterface $store,
        private readonly PaymentAggregationService $payments,
    ) {
    }

    /**
     * @param int[] $customerIds
     * @param array{0: string, 1: list<int>}|null $visible only bookings matching this condition over
     *        minpin_bookings.id count (BookingScope::bookingCondition()); null counts all of them
     * @return array<int, array{total_bookings:int, total_spent:string, last_booking_gmt:?string}> keyed by customer id;
     *         every requested id is present (zeros/null when the customer has no bookings)
     */
    public function statsFor(array $customerIds, ?array $visible = null): array
    {
        $ids = [];
        foreach ($customerIds as $customerId) {
            $customerId = (int) $customerId;
            if ($customerId > 0) {
                $ids[$customerId] = $customerId;
            }
        }
        if ($ids === []) {
            return [];
        }
        $ids = array_values($ids);

        $stats = [];
        foreach ($ids as $customerId) {
            $stats[$customerId] = ['total_bookings' => 0, 'total_spent' => '0.00', 'last_booking_gmt' => null];
        }

        $table        = $this->store->tableName(self::BOOKINGS_TABLE);
        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        [$also, $alsoArgs] = $visible === null ? ['', []] : [" AND {$visible[0]}", $visible[1]];
        $rows         = $this->store->rawQuery(
            "SELECT id, customer_id, date_created_gmt FROM `{$table}` WHERE customer_id IN ({$placeholders}) AND status <> %s{$also}",
            array_merge($ids, [self::DRAFT_STATUS], $alsoArgs),
        );

        /** @var array<int, int> $customerOfBooking booking id => customer id */
        $customerOfBooking = [];
        /** @var array<int, string> $latestCreated customer id => MySQL datetime */
        $latestCreated = [];
        foreach ($rows as $row) {
            $customerId = (int) ($row['customer_id'] ?? 0);
            if (!isset($stats[$customerId])) {
                continue;
            }
            $customerOfBooking[(int) $row['id']] = $customerId;
            $stats[$customerId]['total_bookings']++;

            $created = (string) ($row['date_created_gmt'] ?? '');
            if ($created !== '' && $created !== '0000-00-00 00:00:00'
                && $created > ($latestCreated[$customerId] ?? '')
            ) {
                $latestCreated[$customerId] = $created;
            }
        }

        foreach ($latestCreated as $customerId => $created) {
            $stats[$customerId]['last_booking_gmt'] = $this->formatGmt($created);
        }

        if ($customerOfBooking === []) {
            return $stats;
        }

        foreach ($this->payments->aggregateMany(array_keys($customerOfBooking)) as $bookingId => $aggregate) {
            $customerId = $customerOfBooking[(int) $bookingId] ?? null;
            if ($customerId === null) {
                continue;
            }
            $stats[$customerId]['total_spent'] = bcadd(
                $stats[$customerId]['total_spent'],
                $aggregate->netPaid,
                self::SCALE,
            );
        }

        return $stats;
    }

    private function formatGmt(string $mysqlDatetime): ?string
    {
        try {
            return (new \DateTimeImmutable($mysqlDatetime, new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z');
        } catch (\Throwable) {
            return null;
        }
    }
}
