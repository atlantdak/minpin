<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Calendar;

use MinPin\Modules\Appointment\Enums\BookingStatus;
use MinPin\Modules\Appointment\Support\CalendarService;
use MinPin\WordPress\Rest\CapChecker;
use MinPin\WordPress\Rest\ErrorFactory;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/** GET /calendar: the visits of a range of site days and who works then. Read-only. */
class CalendarController extends WP_REST_Controller
{
    private const READ_CAP = 'minpin_read_bookings';

    /** Six weeks: the largest month grid. */
    private const MAX_DAYS = 42;

    public function __construct(
        private readonly CalendarService $calendar,
        private readonly CapChecker $capChecker,
    ) {
        $this->namespace = 'minpin/v1';
        $this->rest_base = 'calendar';
    }

    public function register_routes(): void
    {
        $id = ['type' => 'integer', 'minimum' => 1];

        register_rest_route($this->namespace, '/' . $this->rest_base, [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'get_items'],
                'permission_callback' => [$this, 'permission_callback'],
                'args'                => [
                    'from'        => ['type' => 'string', 'required' => true],
                    'to'          => ['type' => 'string', 'required' => true],
                    'employee_id' => $id,
                    'location_id' => $id,
                    'service_id'  => $id,
                    'status'      => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => BookingStatus::schema()]],
                ],
            ],
        ]);
    }

    /** @return bool|WP_Error */
    public function permission_callback(WP_REST_Request $request)
    {
        if (!function_exists('is_user_logged_in') || !is_user_logged_in()) {
            return ErrorFactory::forbidden(__('Authentication required.', 'minpin'));
        }

        return $this->capChecker->can(self::READ_CAP) ? true : ErrorFactory::insufficientCapability(self::READ_CAP);
    }

    /** @param WP_REST_Request $request */
    public function get_items($request): WP_REST_Response|WP_Error
    {
        $from = self::day($request->get_param('from'));
        $to   = self::day($request->get_param('to'));
        if ($from === null || $to === null || $to < $from || $from->diff($to)->days >= self::MAX_DAYS) {
            return ErrorFactory::custom('minpin_calendar_range', __('Choose a range of up to 42 days.', 'minpin'), 400);
        }

        return new WP_REST_Response($this->calendar->build(
            $from->format('Y-m-d'),
            $to->format('Y-m-d'),
            self::id($request->get_param('employee_id')),
            self::id($request->get_param('location_id')),
            self::id($request->get_param('service_id')),
            array_values(array_map('strval', (array) ($request->get_param('status') ?? []))),
        ), 200);
    }

    private static function day(mixed $value): ?\DateTimeImmutable
    {
        $day = is_string($value) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('UTC')) : false;

        // "2026-02-31" parses as March 3.
        return $day !== false && $day->format('Y-m-d') === $value ? $day : null;
    }

    private static function id(mixed $value): ?int
    {
        return (int) $value > 0 ? (int) $value : null;
    }
}
