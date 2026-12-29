<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Reports;

use MinPin\Modules\Appointment\Enums\BookingOrigin;
use MinPin\Modules\Appointment\Enums\BookingStatus;
use MinPin\Modules\Appointment\Payments\Methods\PaymentMethods;
use MinPin\Modules\Appointment\Support\EntityLabelResolver;

/**
 * The analytics as the screen and its files show them. What each number means is in definitions().
 * Money is in hundredths of its currency, one entry per currency, and null for a viewer who may
 * not read payments. A share that has nothing to be a share of is null, never zero.
 *
 * @phpstan-type Money array{currency: string, received: int, refunded: int, revenue: int, discount: int}
 */
final class AnalyticsReport
{
    public const SLICES = ['service', 'employee', 'location', 'status', 'source', 'coupon', 'gateway'];
    /** Slices of visits; the others are of bookings and payments. */
    private const OF_VISITS = ['service', 'employee', 'location', 'status', 'source'];

    /** @param \Closure(string): string|null $gatewayName */
    public function __construct(
        private readonly AnalyticsQuery $query,
        private readonly WorkingTime $working,
        private readonly EntityLabelResolver $labels,
        private readonly ?\Closure $gatewayName = null,
    ) {
    }

    /** @return array<string, string> the meaning of each number, in one sentence for its tooltip */
    public static function definitions(): array
    {
        return [
            'visits'      => __('Visits that start in the period, whatever their status. Drafts are not counted.', 'minpin'),
            'cancelled'   => __('Cancelled visits as a share of all visits of the period.', 'minpin'),
            'no_show'     => __('Visits marked “No show” as a share of all visits of the period.', 'minpin'),
            'revenue'     => RevenueRule::definition(),
            'average'     => __('Revenue divided by the number of bookings that brought money.', 'minpin'),
            'utilization' => __('Time taken by visits divided by the working hours in the current schedule, breaks excluded. Cancelled visits take no time. Visits outside working hours can bring it above 100%.', 'minpin'),
            'customers'   => __('Customers with a visit in the period, each counted once; cancelled visits do not count. New: no visit before the period. Returning: had one before.', 'minpin'),
            'coupons'     => __('Bookings made in the period with a coupon, except cancelled ones.', 'minpin'),
            'discount'    => __('What coupons took off the price of those bookings.', 'minpin'),
            'payments'    => __('Completed payments that make up the revenue. Refunds are not counted as payments.', 'minpin'),
        ];
    }

    /** @return array{period: array<string, mixed>, previous: array<string, mixed>|null, options: array<string, list<array{id: int, label: string}>>, definitions: array<string, string>} */
    public function overview(AnalyticsPeriod $period, ?AnalyticsPeriod $previous, AnalyticsFilter $filter, bool $withMoney): array
    {
        return [
            'period'      => $this->numbers($period, $filter, $withMoney),
            'previous'    => $previous === null ? null : $this->numbers($previous, $filter, $withMoney),
            'options'     => $this->options($period, $filter),
            'definitions' => $withMoney ? self::definitions() : array_diff_key(self::definitions(), array_flip(['revenue', 'average', 'discount', 'payments'])),
        ];
    }

    /** @return array<string, mixed> */
    private function numbers(AnalyticsPeriod $period, AnalyticsFilter $filter, bool $withMoney): array
    {
        $parts   = $period->parts();
        $zeros   = array_fill(0, count($parts), 0);
        $byStatus = [];
        foreach ($this->query->visits($period, $filter, AnalyticsQuery::PART) as $row) {
            $byStatus[$row['status']]               ??= $zeros;
            $byStatus[$row['status']][(int) $row['k']] = $row['visits'];
        }
        $statuses = array_map('array_sum', $byStatus);
        $visits   = array_sum($statuses);

        $booked  = $this->query->bookedMinutes($period, $filter, AnalyticsQuery::PART) + $zeros;
        $working = $this->working->minutes($period, $filter, $this->query->employees($filter));
        ksort($booked);

        $new = $returning = $zeros;
        foreach ($this->query->customers($period, $filter) as $row) {
            $row['is_new'] ? $new[$row['part']] = $row['customers'] : $returning[$row['part']] = $row['customers'];
        }

        $uses  = $zeros;
        $money = [];
        foreach ($this->query->coupons($period, $filter, AnalyticsQuery::PART) as $row) {
            $uses[(int) $row['k']] += $row['uses'];
            $money[$row['currency']]['discount'][(int) $row['k']] = $row['discount'];
        }
        $payments = $zeros;
        $averages = [];
        if ($withMoney) {
            foreach ($this->query->money($period, $filter, AnalyticsQuery::PART) as $row) {
                $payments[(int) $row['k']] += $row['payments'];
                $money[$row['currency']]['received'][(int) $row['k']] = $row['received'];
                $money[$row['currency']]['refunded'][(int) $row['k']] = $row['refunded'];
            }
            $averages = $this->query->paidBookings($period, $filter);
        }
        ksort($money);

        $currencies = [];
        foreach ($withMoney ? $money : [] as $currency => $series) {
            $received = ($series['received'] ?? []) + $zeros;
            $refunded = ($series['refunded'] ?? []) + $zeros;
            $discount = ($series['discount'] ?? []) + $zeros;
            $revenue  = [];
            foreach ($zeros as $i => $_) {
                $revenue[] = $received[$i] - $refunded[$i];
            }
            ksort($discount);
            $paid = $averages[$currency] ?? 0;
            $currencies[] = [
                'currency'      => $currency,
                'received'      => array_sum($received),
                'refunded'      => array_sum($refunded),
                'revenue'       => array_sum($revenue),
                'paid_bookings' => $paid,
                'average'       => $paid === 0 ? null : (int) round(array_sum($revenue) / $paid),
                'discount'      => array_sum($discount),
                'series'        => ['revenue' => $revenue, 'discount' => $discount],
            ];
        }

        // Shares of one status would all read 0% or 100%.
        $shares = $filter->status === null;

        return [
            'from'            => $period->from->format('Y-m-d'),
            'to'              => $period->to->format('Y-m-d'),
            'group'           => $period->group,
            'parts'           => $parts,
            'visits'          => $visits,
            'statuses'        => (object) $statuses,
            'cancelled_rate'  => $shares ? self::share($statuses['cancelled'] ?? 0, $visits) : null,
            'no_show_rate'    => $shares ? self::share($statuses['no-show'] ?? 0, $visits) : null,
            'booked_minutes'  => array_sum($booked),
            'working_minutes' => $working['total'],
            'utilization'     => $shares ? self::share(array_sum($booked), $working['total']) : null,
            'new_customers'   => array_sum($new),
            'returning_customers' => array_sum($returning),
            'coupon_uses'     => array_sum($uses),
            'payments'        => $withMoney ? array_sum($payments) : null,
            'money'           => $withMoney ? $currencies : null,
            'series'          => [
                'statuses'      => (object) $byStatus,
                'booked_minutes' => array_values($booked),
                // A visit counts in the hour it starts: against one hour of work it would read 300%.
                'utilization'   => !$shares || $period->group === 'hour' ? null
                    : array_map(static fn (int $i): ?float => self::share($booked[$i], $working['part'][$i] ?? 0), array_keys($zeros)),
                'new_customers' => $new,
                'returning_customers' => $returning,
                'coupon_uses'   => $uses,
                'payments'      => $withMoney ? $payments : null,
            ],
        ];
    }

    /**
     * One row for every service, employee and so on, the largest revenue first (of the currency
     * with the most rows), then the most visits.
     *
     * @return list<array<string, mixed>>
     */
    public function slice(string $by, AnalyticsPeriod $period, ?AnalyticsPeriod $previous, AnalyticsFilter $filter, bool $withMoney): array
    {
        $rows   = $this->sliceNumbers($by, $period, $filter, $withMoney);
        $before = $previous === null ? [] : $this->sliceNumbers($by, $previous, $filter, $withMoney);
        $names  = $this->names($by, array_keys($rows));
        $out    = [];
        foreach ($rows as $key => $row) {
            $was   = $before[$key] ?? null;
            $out[] = ['key' => (string) $key, 'label' => $names[$key]] + $row + [
                'previous' => $previous === null ? null : [
                    'visits' => $row['visits'] === null ? null : ($was['visits'] ?? 0),
                    'money'  => $withMoney ? ($was['money'] ?? []) : null,
                ],
            ];
        }
        $first = array_count_values(array_merge(...array_map(
            static fn (array $row): array => array_column($row['money'] ?? [], 'currency'),
            $out,
        )));
        arsort($first);
        $main    = (string) array_key_first($first);
        $revenue = static fn (array $row): int => array_column($row['money'] ?? [], 'revenue', 'currency')[$main] ?? 0;
        usort($out, static fn (array $a, array $b): int =>
            [$revenue($b), $b['visits'] ?? $b['coupon_uses'] ?? 0, $a['label']] <=> [$revenue($a), $a['visits'] ?? $a['coupon_uses'] ?? 0, $b['label']]);

        return $out;
    }

    /** @return array<int|string, array<string, mixed>> */
    private function sliceNumbers(string $by, AnalyticsPeriod $period, AnalyticsFilter $filter, bool $withMoney): array
    {
        $ofVisits = in_array($by, self::OF_VISITS, true);
        $visits   = [];
        foreach ($ofVisits ? $this->query->visits($period, $filter, $by) : [] as $row) {
            $visits[$row['k'] ?? ''][$row['status']] = $row['visits'];
        }
        $uses  = [];
        $money = [];
        foreach ($by === 'coupon' ? $this->query->coupons($period, $filter, $by) : [] as $row) {
            $uses[$row['k']] = ($uses[$row['k']] ?? 0) + $row['uses'];
            $money[$row['k']][$row['currency']]['discount'] = $row['discount'];
        }
        $payments = [];
        foreach ($withMoney ? $this->query->money($period, $filter, $by) : [] as $row) {
            $key = $row['k'] ?? '';
            if ($by === 'coupon' && $key === '') {
                continue; // bookings without a coupon
            }
            $payments[$key] = ($payments[$key] ?? 0) + $row['payments'];
            $money[$key][$row['currency']] = ['received' => $row['received'], 'refunded' => $row['refunded']] + ($money[$key][$row['currency']] ?? []);
        }
        $booked  = in_array($by, ['service', 'employee', 'location'], true) ? $this->query->bookedMinutes($period, $filter, $by) : [];
        $working = in_array($by, ['employee', 'location'], true) ? $this->working->minutes($period, $filter, $this->query->employees($filter))[$by] : [];
        // Somebody who worked and had no visits is a row too: that is the one to notice.
        $keys = array_keys($visits + $uses + ($withMoney ? $money : []) + $working);
        $shares = $filter->status === null && $ofVisits && $by !== 'status';

        $out = [];
        foreach ($keys as $key) {
            $all      = array_sum($visits[$key] ?? []);
            $currency = [];
            foreach ($withMoney ? $money[$key] ?? [] : [] as $code => $sums) {
                $currency[] = [
                    'currency' => $code,
                    'received' => $sums['received'] ?? 0,
                    'refunded' => $sums['refunded'] ?? 0,
                    'revenue'  => ($sums['received'] ?? 0) - ($sums['refunded'] ?? 0),
                    'discount' => $sums['discount'] ?? 0,
                ];
            }
            usort($currency, static fn (array $a, array $b): int => $a['currency'] <=> $b['currency']);
            $out[$key] = [
                'visits'          => $ofVisits ? $all : null,
                'cancelled_rate'  => $shares ? self::share($visits[$key]['cancelled'] ?? 0, $all) : null,
                'no_show_rate'    => $shares ? self::share($visits[$key]['no-show'] ?? 0, $all) : null,
                'booked_minutes'  => $booked !== [] || $working !== [] ? ($booked[$key] ?? 0) : null,
                'working_minutes' => $working !== [] ? ($working[$key] ?? 0) : null,
                'utilization'     => $shares ? self::share($booked[$key] ?? 0, $working[$key] ?? 0) : null,
                'coupon_uses'     => $by === 'coupon' ? ($uses[$key] ?? 0) : null,
                'payments'        => $withMoney ? ($payments[$key] ?? 0) : null,
                'money'           => $withMoney ? $currency : null,
            ];
        }

        return $out;
    }

    /**
     * @param list<int|string> $keys
     * @return array<int|string, string>
     */
    private function names(string $by, array $keys): array
    {
        $ids   = array_values(array_filter(array_map('intval', $keys)));
        $known = match ($by) {
            'service'  => $this->labels->serviceLabels($ids),
            'employee' => $this->labels->employeeLabels($ids),
            'location' => $this->labels->locationLabels($ids),
            'status'   => array_combine(BookingStatus::schema(), array_map(static fn (BookingStatus $s): string => $s->label(), BookingStatus::cases())),
            'source'   => array_combine(array_column(BookingOrigin::cases(), 'value'), array_map(static fn (BookingOrigin $o): string => $o->label(), BookingOrigin::cases())),
            default    => [],
        };
        $gateway = $this->gatewayName ?? PaymentMethods::nameOf(...);
        $out     = [];
        foreach ($keys as $key) {
            $out[$key] = match (true) {
                isset($known[$key])   => $known[$key],
                $key === ''           => match ($by) {
                    'location' => __('No location', 'minpin'),
                    'source'   => __('Unknown', 'minpin'),
                    default    => __('Not set', 'minpin'),
                },
                $by === 'gateway'     => $gateway((string) $key),
                $by === 'coupon'      => (string) $key,
                /* translators: %s: the number of a record that has been deleted. */
                default               => sprintf(__('Deleted (#%s)', 'minpin'), $key),
            };
        }

        return $out;
    }

    /** @return array<string, list<array{id: int, label: string}>> */
    private function options(AnalyticsPeriod $period, AnalyticsFilter $filter): array
    {
        $out = [];
        foreach ($this->query->options($period, $filter) as $by => $ids) {
            $names = $this->names($by, $ids);
            asort($names, SORT_NATURAL | SORT_FLAG_CASE);
            $out[$by] = array_map(static fn (int $id, string $label): array => ['id' => $id, 'label' => $label], array_keys($names), $names);
        }

        return $out;
    }

    /** In percent with one decimal. */
    private static function share(int $part, int $whole): ?float
    {
        return $whole === 0 ? null : round($part * 100 / $whole, 1);
    }
}
