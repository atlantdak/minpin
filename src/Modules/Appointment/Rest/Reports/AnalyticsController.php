<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Reports;

use MinPin\Modules\Appointment\Enums\BookingStatus;
use MinPin\Modules\Appointment\Reports\AnalyticsCsv;
use MinPin\Modules\Appointment\Reports\AnalyticsFilter;
use MinPin\Modules\Appointment\Reports\AnalyticsPeriod;
use MinPin\Modules\Appointment\Reports\AnalyticsReport;
use MinPin\Modules\Appointment\Scope\BookingScope;
use MinPin\Modules\Appointment\Scope\BookingScopeSource;
use MinPin\WordPress\Rest\CapChecker;
use MinPin\WordPress\Rest\ErrorFactory;
use MinPin\WordPress\Rest\SiteDay;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * GET /reports/analytics         the numbers of a period, by time, with the period before
 * GET /reports/analytics/slice   the same by service, employee, location, status, source, coupon or payment method
 * GET /reports/analytics/export  one of these tables as CSV
 *
 * A viewer with a scope gets their own visits and the share of the money that belongs to them.
 * Money needs minpin_read_payments: without it the sums are null and the payment methods refused.
 */
final class AnalyticsController
{
    public const REQUIRED_CAP = 'minpin_view_dashboard';
    private const PAYMENTS_CAP = 'minpin_read_payments';

    /** @param (\Closure(): \DateTimeImmutable)|null $now */
    public function __construct(
        private readonly AnalyticsReport $report,
        private readonly CapChecker $capChecker,
        private readonly \DateTimeZone $siteTimezone,
        private readonly int $weekStart = 1,
        private readonly ?BookingScopeSource $scope = null,
        private readonly ?\Closure $now = null,
    ) {
    }

    public function register_routes(): void
    {
        $id      = ['type' => 'integer', 'minimum' => 1];
        $day     = ['type' => 'string', 'pattern' => SiteDay::PATTERN, 'required' => true];
        $filters = [
            'from'     => $day,
            'to'       => $day,
            'group'    => ['type' => 'string', 'enum' => AnalyticsPeriod::GROUPS],
            'compare'  => ['type' => 'boolean', 'default' => true],
            'service'  => $id,
            'employee' => $id,
            'location' => $id,
            'status'   => ['type' => 'string', 'enum' => array_values(array_diff(BookingStatus::schema(), [BookingStatus::Draft->value]))],
        ];
        foreach ([
            ''        => ['get_overview', []],
            '/slice'  => ['get_slice', ['by' => ['type' => 'string', 'enum' => AnalyticsReport::SLICES, 'required' => true]]],
            '/export' => ['get_export', ['by' => ['type' => 'string', 'enum' => ['time', ...AnalyticsReport::SLICES], 'required' => true]]],
        ] as $path => [$callback, $args]) {
            register_rest_route('minpin/v1', '/reports/analytics' . $path, [[
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, $callback],
                'permission_callback' => [$this, 'permission_callback'],
                'args'                => $filters + $args,
            ]]);
        }
    }

    public function permission_callback(WP_REST_Request $request): bool|WP_Error
    {
        if (!function_exists('is_user_logged_in') || !is_user_logged_in()) {
            return ErrorFactory::forbidden(__('Authentication required.', 'minpin'));
        }
        if (!$this->capChecker->can(self::REQUIRED_CAP)) {
            return ErrorFactory::insufficientCapability(self::REQUIRED_CAP);
        }

        return $request->get_param('by') === 'gateway' && !$this->mayReadMoney()
            ? ErrorFactory::insufficientCapability(self::PAYMENTS_CAP)
            : true;
    }

    public function get_overview(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $period = $this->period($request);

        return $period === null ? self::refusePeriod() : new WP_REST_Response(
            $this->report->overview($period, $this->previous($period, $request), $this->filter($request), $this->mayReadMoney()),
            200,
        );
    }

    public function get_slice(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $period = $this->period($request);

        return $period === null ? self::refusePeriod() : new WP_REST_Response(['rows' => $this->report->slice(
            (string) $request->get_param('by'),
            $period,
            $this->previous($period, $request),
            $this->filter($request),
            $this->mayReadMoney(),
        )], 200);
    }

    /** One portion, in the shape of the other exports (core/csv/exportCsv.ts). */
    public function get_export(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $period = $this->period($request);
        if ($period === null) {
            return self::refusePeriod();
        }
        $by = (string) $request->get_param('by');
        if ($by === 'time') {
            $numbers = $this->report->overview($period, null, $this->filter($request), $this->mayReadMoney())['period'];
            [$csv, $count] = [AnalyticsCsv::byTime($numbers), count($numbers['parts'])];
        } else {
            $rows = $this->report->slice($by, $period, null, $this->filter($request), $this->mayReadMoney());
            [$csv, $count] = [AnalyticsCsv::bySlice($rows), count($rows)];
        }

        return new WP_REST_Response(['csv' => $csv, 'count' => $count, 'next_cursor' => null], 200);
    }

    private function mayReadMoney(): bool
    {
        return $this->capChecker->can(self::PAYMENTS_CAP);
    }

    private function period(WP_REST_Request $request): ?AnalyticsPeriod
    {
        $group = $request->get_param('group');

        return AnalyticsPeriod::of(
            (string) $request->get_param('from'),
            (string) $request->get_param('to'),
            $group === null || $group === '' ? null : (string) $group,
            $this->siteTimezone,
            $this->weekStart,
        );
    }

    private function previous(AnalyticsPeriod $period, WP_REST_Request $request): ?AnalyticsPeriod
    {
        $now = $this->now !== null ? ($this->now)() : new \DateTimeImmutable('now');

        return in_array($request->get_param('compare'), [false, 0, '0', 'false'], true) ? null
            : $period->previous($now->setTimezone($this->siteTimezone));
    }

    private function filter(WP_REST_Request $request): AnalyticsFilter
    {
        $id     = static fn (string $name): ?int => (int) $request->get_param($name) > 0 ? (int) $request->get_param($name) : null;
        $status = (string) $request->get_param('status');

        return new AnalyticsFilter(
            // No scope source is deny-all, never everything.
            $this->scope?->current() ?? BookingScope::denyAll(),
            $id('service'),
            $id('employee'),
            $id('location'),
            $status === '' ? null : $status,
        );
    }

    private static function refusePeriod(): WP_Error
    {
        return ErrorFactory::custom(
            'minpin_invalid_period',
            __('Choose an end date on or after the start date, and larger steps for a long period.', 'minpin'),
            400,
        );
    }
}
