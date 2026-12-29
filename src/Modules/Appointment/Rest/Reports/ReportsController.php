<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Reports;

use MinPin\Modules\Appointment\Support\OverviewBoardService;
use MinPin\Modules\Appointment\Support\OverviewReportService;
use MinPin\WordPress\Rest\CapChecker;
use MinPin\WordPress\Rest\ErrorFactory;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

class ReportsController extends WP_REST_Controller
{
    private const REQUIRED_CAP = 'minpin_view_dashboard';
    private const PAYMENTS_CAP = 'minpin_read_payments';

    public function __construct(
        private readonly OverviewReportService $overview,
        private readonly CapChecker $capChecker,
        private readonly ?OverviewBoardService $board = null,
    ) {
        $this->namespace = 'minpin/v1';
        $this->rest_base = 'reports';
    }

    public function register_routes(): void
    {
        register_rest_route($this->namespace, '/' . $this->rest_base . '/overview', [
            [
                'methods' => WP_REST_Server::READABLE,
                'callback' => [$this, 'get_overview'],
                'permission_callback' => [$this, 'permission_callback'],
            ],
        ]);

        // The 30-day chart, read only when it is asked for: the dashboard itself loads seven days.
        register_rest_route($this->namespace, '/' . $this->rest_base . '/revenue', [
            [
                'methods' => WP_REST_Server::READABLE,
                'callback' => [$this, 'get_revenue'],
                'permission_callback' => [$this, 'revenue_permission_callback'],
                'args' => [
                    'days' => ['type' => 'integer', 'enum' => [7, 30], 'default' => 30],
                ],
            ],
        ]);
    }

    /** @return bool|WP_Error */
    public function permission_callback(WP_REST_Request $request)
    {
        $isLoggedIn = function_exists('is_user_logged_in') && is_user_logged_in();
        if (!$isLoggedIn) {
            return ErrorFactory::forbidden(__('Authentication required.', 'minpin'));
        }

        if (!$this->capChecker->can(self::REQUIRED_CAP)) {
            return ErrorFactory::insufficientCapability(self::REQUIRED_CAP);
        }

        return true;
    }

    /** @return bool|WP_Error */
    public function revenue_permission_callback(WP_REST_Request $request)
    {
        $allowed = $this->permission_callback($request);
        if ($allowed !== true) {
            return $allowed;
        }

        return $this->capChecker->can(self::PAYMENTS_CAP)
            ? true
            : ErrorFactory::insufficientCapability(self::PAYMENTS_CAP);
    }

    public function get_overview(WP_REST_Request $request): WP_REST_Response
    {
        $now     = new \DateTimeImmutable('now');
        $payload = $this->overview->build(
            $now,
            canReadPayments: $this->capChecker->can(self::PAYMENTS_CAP),
            canReadActivityLog: $this->capChecker->can('minpin_view_activity_log'),
        );
        if ($this->board !== null) {
            $payload['board'] = $this->board->build($now, $this->capChecker->can(...));
        }

        return new WP_REST_Response($payload, 200);
    }

    public function get_revenue(WP_REST_Request $request): WP_REST_Response
    {
        $days = (int) ($request->get_param('days') ?? 30) === 7 ? 7 : 30;

        return new WP_REST_Response(
            ['points' => $this->overview->revenue(new \DateTimeImmutable('now'), $days)],
            200,
        );
    }
}
