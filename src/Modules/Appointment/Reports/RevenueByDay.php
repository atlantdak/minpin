<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Reports;

use MinPin\Modules\Appointment\Scope\BookingScopeSource;

/**
 * The revenue of the last days for the Overview: the numbers of the analytics (RevenueRule), so the
 * two screens never disagree. The Overview shows one amount, so currencies are added up.
 *
 * Without a scope source nothing is counted, like the rest of the money a scope would narrow.
 */
class RevenueByDay
{
    public function __construct(
        private readonly AnalyticsQuery $query,
        private readonly ?BookingScopeSource $scope,
    ) {
    }

    /**
     * @param \DateTimeImmutable $last the last day, in the site's zone
     * @return array<string, float> site day => net revenue, every day of the period present
     */
    public function until(\DateTimeImmutable $last, int $days): array
    {
        $period = AnalyticsPeriod::of(
            $last->modify('-' . ($days - 1) . ' days')->format('Y-m-d'),
            $last->format('Y-m-d'),
            'day',
            $last->getTimezone(),
        );
        if ($period === null) {
            return [];
        }
        $cents = array_fill(0, count($period->starts()), 0);
        $scope = $this->scope?->current();
        if ($scope !== null && !$scope->matchesNoBookings()) {
            foreach ($this->query->money($period, new AnalyticsFilter($scope), AnalyticsQuery::PART) as $row) {
                $cents[(int) $row['k']] += $row['received'] - $row['refunded'];
            }
        }

        return array_combine(array_column($period->parts(), 'from'), array_map(static fn (int $sum): float => $sum / 100, $cents));
    }
}
