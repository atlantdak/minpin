<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Availability;

use MinPin\Core\DateTime\SiteClock;
use MinPin\Core\Security\ClientIpResolver;
use MinPin\Core\Security\RateLimiter;
use MinPin\Core\Security\TrustedProxies;
use MinPin\Modules\Appointment\AvailabilityCalculator;
use MinPin\Modules\Appointment\Repositories\EmployeeRepository;
use MinPin\Modules\Appointment\Repositories\ServiceRepository;
use MinPin\WordPress\Rest\ErrorFactory;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * API Availability controller — GET /minpin/v1/availability.
 *
 * PUBLIC compute endpoint: permission_callback always returns true.
 * Per-IP rate limit: 30 requests / 60 seconds (bucket: availability:ip:<sha256(ip)>).
 *
 * Delegates to AvailabilityCalculator::getAvailableSlots() (existing calculator)
 * and serializes the nested output into the flat shape via AvailabilitySerializer.
 *
 * Params:
 *   service_id   (int, required)
 *   from         (string, optional, Y-m-d — default: today)
 *   to           (string, optional, Y-m-d, exclusive — default: from+30d)
 *                A malformed date, `to` before `from` or more than MAX_RANGE_DAYS → 400.
 *   employee_id  (int, optional) — forwarded as employee_in filter
 *   location_id  (int, optional) — forwarded as location_in filter
 *   capacity     (int, optional) — people in the visit; only slots with room for all of them
 *   timezone     (string, optional) — IANA identifier for output conversion;
 *                falls back to site timezone (wp_timezone_string()).
 *                Invalid value → 400 rest_invalid_timezone.
 *   include_past_hours (bool, optional) — also return today's hours that have passed.
 *                Honoured only for minpin_manage_bookings; ignored for everyone else.
 *
 */
class AvailabilityController extends WP_REST_Controller
{
    private const PUBLISHED = 'published';

    private const RATE_LIMIT_COUNT  = 30;
    private const RATE_LIMIT_WINDOW = 60; // seconds

    /** Work per request is proportional to the range. The booking form asks for 61 days at most, the admin for one. */
    private const MAX_RANGE_DAYS = 92;

    public function __construct(
        private readonly AvailabilityCalculator $calculator,
        private readonly ServiceRepository $serviceRepo,
        private readonly AvailabilitySerializer $serializer,
        private readonly ?RateLimiter $rateLimiter = null,
        private readonly ?ClientIpResolver $ipResolver = null,
        private readonly ?TrustedProxies $trustedProxies = null,
        /** Null only in tests that do not look at employees. */
        private readonly ?EmployeeRepository $employeeRepo = null,
    ) {
        $this->namespace = 'minpin/v1';
        $this->rest_base = 'availability';
    }

    // -------------------------------------------------------------------------
    // Route registration
    // -------------------------------------------------------------------------

    public function register_routes(): void
    {
        register_rest_route($this->namespace, '/' . $this->rest_base, [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'get_items'],
                'permission_callback' => [$this, 'get_items_permissions_check'],
                'args'                => [
                    'service_id' => [
                        'description'       => 'Service ID to check availability for.',
                        'type'              => 'integer',
                        'required'          => true,
                        'sanitize_callback' => 'absint',
                    ],
                    'from' => [
                        'description' => 'Start date (Y-m-d). Defaults to today.',
                        'type'        => 'string',
                    ],
                    'to' => [
                        'description' => 'End date exclusive (Y-m-d). Defaults to from+30d. At most 92 days after from.',
                        'type'        => 'string',
                    ],
                    'employee_id' => [
                        'description'       => 'Optional employee filter.',
                        'type'              => 'integer',
                        'sanitize_callback' => 'absint',
                    ],
                    'location_id' => [
                        'description'       => 'Optional location filter.',
                        'type'              => 'integer',
                        'sanitize_callback' => 'absint',
                    ],
                    'capacity' => [
                        'description'       => 'People in the visit: only times with room for all of them.',
                        'type'              => 'integer',
                        'sanitize_callback' => 'absint',
                    ],
                    'exclude_booking_id' => [
                        'description'       => 'The booking being changed: its own time counts as free. Ignored without minpin_manage_bookings.',
                        'type'              => 'integer',
                        'sanitize_callback' => 'absint',
                    ],
                    'include_past_hours' => [
                        'description' => "Also return today's hours that have passed. Ignored without minpin_manage_bookings.",
                        'type'        => 'boolean',
                    ],
                    'timezone' => [
                        'description' => 'IANA timezone for output conversion (e.g. "Europe/Berlin"). Falls back to site timezone.',
                        'type'        => 'string',
                    ],
                ],
            ],
        ]);
    }

    // -------------------------------------------------------------------------
    // Permission — public compute endpoint
    // -------------------------------------------------------------------------

    /**
     * Public endpoint: always allowed. Rate limiting is enforced inside get_items().
     *
     * @return true
     */
    public function get_items_permissions_check($request): bool
    {
        return true;
    }

    // -------------------------------------------------------------------------
    // GET /minpin/v1/availability
    // -------------------------------------------------------------------------

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function get_items($request)
    {
        /** @var WP_REST_Request $request */

        // Per-IP rate limit gate (30 req / 60 s).
        if ($this->rateLimiter !== null) {
            $ip = $this->getClientIp();
            $bucket = 'availability:ip:' . hash('sha256', $ip);
            $decision = $this->rateLimiter->check($bucket, self::RATE_LIMIT_COUNT, self::RATE_LIMIT_WINDOW);
            if (!$decision->allowed) {
                return new WP_Error(
                    'minpin_rate_limited',
                    __('Too many requests. Please wait before trying again.', 'minpin'),
                    ['status' => 429, 'retry_after' => $decision->retryAfter],
                );
            }
        }

        // service_id required
        $serviceId = $request->get_param('service_id');
        if (!$serviceId || (int) $serviceId <= 0) {
            return ErrorFactory::custom('minpin_missing_param', 'service_id is required.', 400);
        }

        $service = $this->serviceRepo->findById((int) $serviceId);
        $isStaff = current_user_can('minpin_manage_bookings');
        if ($service === null || (!$isStaff && $service->getStatus() !== self::PUBLISHED)) {
            return ErrorFactory::custom('minpin_service_not_found', __('Service not found.', 'minpin'), 404);
        }

        // Date range defaults
        $from = (string) ($request->get_param('from') ?: (new SiteClock())->today());
        if (!SiteClock::isDate($from)) {
            return $this->invalidRange('from must be a calendar date in Y-m-d format.');
        }
        $to = (string) ($request->get_param('to') ?: (new \DateTimeImmutable($from))->modify('+30 days')->format('Y-m-d'));
        if (!SiteClock::isDate($to)) {
            return $this->invalidRange('to must be a calendar date in Y-m-d format.');
        }
        if ($to < $from) {
            return $this->invalidRange('to must not be before from.');
        }
        if ((new \DateTimeImmutable($from))->diff(new \DateTimeImmutable($to))->days > self::MAX_RANGE_DAYS) {
            return $this->invalidRange(sprintf('The range must not be longer than %d days.', self::MAX_RANGE_DAYS));
        }

        // Build args for AvailabilityCalculator
        $args = [
            'date_from'  => $from,
            'date_to'    => $to,
            'whole_days' => (bool) $request->get_param('include_past_hours') && $isStaff,
        ];

        $employeeId = $request->get_param('employee_id');
        if ($employeeId !== null && (int) $employeeId > 0) {
            $args['employee_in'] = [(int) $employeeId];
        }
        // Drafts and people who have left are not for visitors, like in the booking form.
        if (!$isStaff && $this->employeeRepo !== null) {
            $args['employee_in'] = $this->publishedAmong($args['employee_in'] ?? $service->getEmployeeIds());
            if ($args['employee_in'] === [] && (int) $employeeId > 0) {
                return ErrorFactory::custom('minpin_employee_not_found', __('Employee not found.', 'minpin'), 404);
            }
        }

        $locationId = $request->get_param('location_id');
        if ($locationId !== null && (int) $locationId > 0) {
            $args['location_in'] = [(int) $locationId];
        }

        $excluded = (int) $request->get_param('exclude_booking_id');
        if ($excluded > 0 && $isStaff) {
            $args['booking_not_in'] = [$excluded];
        }

        $capacity = (int) $request->get_param('capacity');
        if ($capacity > 0) {
            $args['capacity'] = $capacity;
        }

        // Resolve and validate timezone: param → site option → (invalid → 400)
        $timezone = $request->get_param('timezone');
        if (empty($timezone)) {
            $timezone = function_exists('wp_timezone_string') ? wp_timezone_string() : 'UTC';
        }

        // Invalid timezone → 400 (matches ReservationsController behaviour)
        try {
            new \DateTimeZone((string) $timezone);
        } catch (\Throwable) {
            return ErrorFactory::custom(
                'rest_invalid_timezone',
                "Invalid IANA timezone: {$timezone}",
                400,
            );
        }

        $nested = $this->calculator->getAvailableSlots($service, $args);

        $envelope = $this->serializer->serialize(
            serviceId: (int) $serviceId,
            nested: $nested,
            service: $service,
            timezone: $timezone,
            timezoneSource: 'location',
            filterEmployeeId: ($employeeId !== null && (int) $employeeId > 0) ? (int) $employeeId : null,
            filterLocationId: ($locationId !== null && (int) $locationId > 0) ? (int) $locationId : null,
        );

        return new WP_REST_Response($envelope, 200);
    }

    // -------------------------------------------------------------------------
    // Schema
    // -------------------------------------------------------------------------

    public function get_item_schema(): array
    {
        return [
            '$schema'    => 'http://json-schema.org/draft-04/schema#',
            'title'      => 'availability',
            'type'       => 'object',
            'properties' => [
                'service_id'      => ['type' => 'integer'],
                'employee_id'     => ['type' => 'integer'],
                'location_id'     => ['type' => 'integer'],
                'timezone'        => ['type' => 'string'],
                'timezone_source' => ['type' => 'string'],
                'slots'           => [
                    'type'  => 'array',
                    'items' => [
                        'type'       => 'object',
                        'properties' => [
                            'start_gmt'       => ['type' => 'string', 'format' => 'date-time'],
                            'end_gmt'         => ['type' => 'string', 'format' => 'date-time'],
                            'employee_id'     => ['type' => 'integer'],
                            'location_id'     => ['type' => ['integer', 'null']],
                            'seats_available' => ['type' => 'integer'],
                            'price'           => ['type' => 'string'],
                        ],
                    ],
                ],
            ],
        ];
    }

    // -------------------------------------------------------------------------
    // Internal helpers
    // -------------------------------------------------------------------------

    /**
     * @param int[] $ids
     * @return list<int>
     */
    private function publishedAmong(array $ids): array
    {
        $published = [];
        foreach ($this->employeeRepo?->findByIds($ids) ?? [] as $employee) {
            if ($employee->getStatus() === self::PUBLISHED) {
                $published[] = (int) $employee->getId();
            }
        }

        return $published;
    }

    private function invalidRange(string $message): WP_Error
    {
        return ErrorFactory::custom('rest_invalid_param', $message, 400);
    }

    /**
     * Client IP for the rate-limit bucket (spec F17, D13): X-Forwarded-For counts only
     * when REMOTE_ADDR is a trusted proxy.
     */
    private function getClientIp(): string
    {
        $resolver = $this->ipResolver ?? new ClientIpResolver();
        $proxies  = $this->trustedProxies ?? new TrustedProxies();

        return ClientIpResolver::network($resolver->resolve($_SERVER, $proxies->cidrs()));
    }
}
