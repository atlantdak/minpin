<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Reports;

use MinPin\Modules\Appointment\Enums\BookingStatus;
use MinPin\Modules\Appointment\Rest\Shared\CsvRecord;

/** The tables of the analytics as CSV files; each currency has its own columns. */
final class AnalyticsCsv
{
    /** @param array<string, mixed> $numbers `period` of AnalyticsReport::overview() */
    public static function byTime(array $numbers): string
    {
        $statuses = array_intersect(BookingStatus::schema(), array_keys((array) $numbers['series']['statuses']));
        $money    = $numbers['money'] ?? [];
        $lines    = [[
            __('From', 'minpin'), __('To', 'minpin'), __('Visits', 'minpin'),
            ...array_map(static fn (string $s): string => BookingStatus::from($s)->label(), $statuses),
            __('Booked hours', 'minpin'), __('Utilization, %', 'minpin'),
            __('New customers', 'minpin'), __('Returning customers', 'minpin'), __('Coupon uses', 'minpin'),
            ...($numbers['payments'] === null ? [] : [__('Payments', 'minpin')]),
            ...self::perCurrency(array_column($money, 'currency'), [__('Revenue', 'minpin'), __('Discounts', 'minpin')]),
        ]];
        $series = $numbers['series'];
        foreach ($numbers['parts'] as $i => $part) {
            $visits  = array_map(static fn (string $s): int => ((array) $series['statuses'])[$s][$i], $statuses);
            $lines[] = [
                $part['from'], $part['to'], array_sum($visits), ...$visits,
                self::hours($series['booked_minutes'][$i]), $series['utilization'][$i] ?? '',
                $series['new_customers'][$i], $series['returning_customers'][$i], $series['coupon_uses'][$i],
                ...($numbers['payments'] === null ? [] : [$series['payments'][$i]]),
                ...array_merge(...array_map(static fn (array $m): array => [
                    self::amount($m['series']['revenue'][$i]), self::amount($m['series']['discount'][$i]),
                ], $money)),
            ];
        }

        return self::file($lines);
    }

    /** @param list<array<string, mixed>> $rows AnalyticsReport::slice() */
    public static function bySlice(array $rows): string
    {
        $currencies = array_values(array_unique(array_merge(...array_map(
            static fn (array $row): array => array_column($row['money'] ?? [], 'currency'),
            $rows,
        ))));
        sort($currencies);
        // Only the columns this slice has.
        $columns = array_filter([
            'visits'         => __('Visits', 'minpin'),
            'cancelled_rate' => __('Cancelled, %', 'minpin'),
            'no_show_rate'   => __('No show, %', 'minpin'),
            'booked_minutes' => __('Booked hours', 'minpin'),
            'working_minutes' => __('Working hours', 'minpin'),
            'utilization'    => __('Utilization, %', 'minpin'),
            'coupon_uses'    => __('Coupon uses', 'minpin'),
            'payments'       => __('Payments', 'minpin'),
        ], static fn (string $name): bool => array_filter(array_column($rows, $name), static fn (mixed $v): bool => $v !== null) !== [], ARRAY_FILTER_USE_KEY);
        $sums  = ['received' => __('Received', 'minpin'), 'refunded' => __('Refunded', 'minpin'), 'revenue' => __('Revenue', 'minpin'), 'discount' => __('Discounts', 'minpin')];
        $lines = [[__('Name', 'minpin'), ...array_values($columns), ...self::perCurrency($currencies, array_values($sums))]];
        foreach ($rows as $row) {
            $money = array_column($row['money'] ?? [], null, 'currency');
            $cells = [];
            foreach ($currencies as $currency) {
                foreach (array_keys($sums) as $sum) {
                    $cells[] = self::amount($money[$currency][$sum] ?? 0);
                }
            }
            $lines[] = [
                $row['label'],
                ...array_map(static fn (string $name): mixed => str_ends_with($name, '_minutes') && $row[$name] !== null
                    ? self::hours($row[$name]) : ($row[$name] ?? ''), array_keys($columns)),
                ...$cells,
            ];
        }

        return self::file($lines);
    }

    /**
     * @param list<string> $currencies
     * @param list<string> $names
     * @return list<string> "Revenue, EUR"
     */
    private static function perCurrency(array $currencies, array $names): array
    {
        return array_merge(...array_map(
            static fn (string $currency): array => array_map(static fn (string $name): string => "{$name}, {$currency}", $names),
            $currencies,
        ));
    }

    /** @param list<list<mixed>> $lines */
    private static function file(array $lines): string
    {
        return CsvRecord::BOM . implode('', array_map(CsvRecord::of(...), $lines));
    }

    private static function hours(int $minutes): string
    {
        return number_format($minutes / 60, 2, '.', '');
    }

    private static function amount(int $hundredths): string
    {
        return ($hundredths < 0 ? '-' : '') . intdiv(abs($hundredths), 100) . '.' . str_pad((string) (abs($hundredths) % 100), 2, '0', STR_PAD_LEFT);
    }
}
