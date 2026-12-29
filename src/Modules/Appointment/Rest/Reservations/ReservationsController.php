<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Reservations;

use MinPin\Modules\Appointment\Entities\Reservation;
use MinPin\Modules\Appointment\Repositories\ReservationRepository;
use MinPin\Modules\Appointment\Support\EntityLabelResolver;
use MinPin\Modules\Appointment\Support\ReservationLabelSet;
use MinPin\WordPress\Rest\CapChecker;
use MinPin\WordPress\Rest\ErrorFactory;
use MinPin\WordPress\Rest\PipelineContext;
use MinPin\WordPress\Rest\ResponsePipeline;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * API top-level Reservations controller — read-only.
 *
 * Provides GET /reservations and GET /reservations/{id}.
 * POST/PUT/DELETE are intentionally absent: reservation writes go through
 * PUT /bookings/{id} per master spec §3.2.
 *
 * Namespace:  minpin/v1
 * Rest base:  reservations
 * Permission: minpin_read_bookings
 *
 * @see /wp-content/plugins/minpin/docs/superpowers/plans/2026-04-18-phase-5b3a-3-booking-core.md §Task 20
 * @see /wp-content/plugins/minpin/docs/superpowers/specs/2026-04-16-phase-5b3a-wc-style-api-design.md §3.2
 */
class ReservationsController extends WP_REST_Controller
{
    private const REQUIRED_CAP = 'minpin_read_bookings';

    public function __construct(
        private readonly ReservationRepository $repo,
        private readonly ReservationSerializer $serializer,
        private readonly ReservationFilterBuilder $filterBuilder,
        private readonly ResponsePipeline $pipeline,
        private readonly CapChecker $capChecker,
        /** @var \MinPin\WordPress\Rest\EmbedProvider[] */
        private readonly array $embedProviders = [],
        /**
         * Resolves service/employee/location IDs to names. When null, the
         * service_name/employee_name/location_name fields serialize as null.
         */
        private readonly ?EntityLabelResolver $labelResolver = null,
    ) {
        $this->namespace = 'minpin/v1';
        $this->rest_base = 'reservations';
    }

    /**
     * Batch-resolve service/employee/location labels for a set of reservations.
     * One query per entity type (no N+1). Null when no resolver or no reservations.
     *
     * @param Reservation[] $reservations
     */
    private function buildLabels(array $reservations): ?ReservationLabelSet
    {
        if ($this->labelResolver === null) {
            return null;
        }

        $serviceIds  = [];
        $employeeIds = [];
        $locationIds = [];
        foreach ($reservations as $reservation) {
            $sid = $reservation->getServiceId();
            if ($sid) {
                $serviceIds[] = $sid;
            }
            $eid = $reservation->getEmployeeId();
            if ($eid) {
                $employeeIds[] = $eid;
            }
            $lid = $reservation->getLocationId();
            if ($lid) {
                $locationIds[] = $lid;
            }
        }

        if (empty($serviceIds) && empty($employeeIds) && empty($locationIds)) {
            return null;
        }

        return new ReservationLabelSet(
            $this->labelResolver->serviceLabels($serviceIds),
            $this->labelResolver->employeeLabels($employeeIds),
            $this->labelResolver->locationLabels($locationIds),
        );
    }

    public function register_routes(): void
    {
        register_rest_route($this->namespace, '/' . $this->rest_base, [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'get_items'],
                'permission_callback' => [$this, 'permission_callback'],
                'args'                => $this->collection_args(),
            ],
        ]);

        register_rest_route($this->namespace, '/' . $this->rest_base . '/(?P<id>[\d]+)', [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'get_item'],
                'permission_callback' => [$this, 'permission_callback'],
                'args'                => [
                    'id' => ['type' => 'integer', 'sanitize_callback' => 'absint'],
                ],
            ],
        ]);
    }

    // ---------------------------------------------------------------------------
    // Permission
    // ---------------------------------------------------------------------------

    /**
     * @return bool|WP_Error
     */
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

    // ---------------------------------------------------------------------------
    // GET /reservations
    // ---------------------------------------------------------------------------

    public function get_items($request): WP_REST_Response|WP_Error
    {
        /** @var WP_REST_Request $request */

        // Validate + resolve ?timezone= up front — before touching the repo.
        $outputTimezoneOrError = $this->resolveOutputTimezone($request);
        if ($outputTimezoneOrError instanceof \WP_Error) {
            return $outputTimezoneOrError;
        }

        $criteria = $this->filterBuilder->fromRequest($request);

        // Extract pagination from criteria (or use defaults)
        $page    = (int) ($criteria['page'] ?? 1);
        $perPage = (int) ($criteria['per_page'] ?? 10);

        // Strip only response-time hint keys that must NOT reach the repo.
        // __booking_subquery IS passed through — the repo's buildRestQuery() handles it.
        // Use the already-validated output timezone from resolveOutputTimezone() above.
        $outputTimezone = $outputTimezoneOrError; // string|null (WP_Error already returned above)
        $repoCriteria   = $this->stripTimezoneMetaCriteria($criteria);
        $repoCriteria['page']     = $page;
        $repoCriteria['per_page'] = $perPage;

        $reservations = $this->repo->findAll($repoCriteria);
        $total        = $this->repo->count($repoCriteria);

        $context = $request->get_param('context') ?: 'view';
        $labels  = $this->buildLabels($reservations);
        $items   = array_map(
            fn (Reservation $r) => $this->serializer->toArray($r, $context, $outputTimezone, $labels),
            $reservations,
        );

        $items = $this->applyPipeline($items, $request);

        $totalPages = $total === 0 ? 0 : (int) ceil($total / max(1, $perPage));

        $response = new WP_REST_Response($items, 200);
        $response->header('X-WP-Total', (string) $total);
        $response->header('X-WP-TotalPages', (string) $totalPages);
        $this->addLinkHeaders($response, $request, $page, $totalPages);

        return $response;
    }

    // ---------------------------------------------------------------------------
    // GET /reservations/{id}
    // ---------------------------------------------------------------------------

    public function get_item($request): WP_REST_Response|WP_Error
    {
        /** @var WP_REST_Request $request */

        // Validate + resolve ?timezone= — same guard as get_items().
        $outputTimezoneOrError = $this->resolveOutputTimezone($request);
        if ($outputTimezoneOrError instanceof \WP_Error) {
            return $outputTimezoneOrError;
        }

        $id          = (int) $request->get_param('id');
        $reservation = $this->repo->findById($id);

        if ($reservation === null) {
            return ErrorFactory::custom('minpin_reservation_not_found', __('Reservation not found.', 'minpin'), 404);
        }

        /** @var Reservation $reservation */
        $context = $request->get_param('context') ?: 'view';
        $labels  = $this->buildLabels([$reservation]);
        $items   = $this->applyPipeline(
            [$this->serializer->toArray($reservation, $context, $outputTimezoneOrError, $labels)],
            $request,
        );

        return new WP_REST_Response($items[0] ?? [], 200);
    }

    // ---------------------------------------------------------------------------
    // Schema
    // ---------------------------------------------------------------------------

    public function get_item_schema(): array
    {
        return $this->serializer->schema();
    }

    // ---------------------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------------------

    /**
     * Emit RFC 5988 Link: next/prev headers per master spec §7.
     *
     * All current request query params (filters, per_page, timezone, etc.) are preserved in
     * the next/prev URLs — only the `page` param is overridden.
     */
    private function addLinkHeaders(
        WP_REST_Response $response,
        WP_REST_Request $request,
        int $page,
        int $totalPages,
    ): void {
        $links   = [];
        $baseUrl = rest_url($this->namespace . '/' . $this->rest_base);

        // Derive base query args from the current request, preserving all filter params.
        $baseArgs = $request->get_params();
        unset($baseArgs['page']);

        if ($page < $totalPages) {
            $nextArgs = array_merge($baseArgs, ['page' => $page + 1]);
            $nextUrl  = $this->normalizeArrayQueryArgs(add_query_arg($nextArgs, $baseUrl));
            $links[]  = "<{$nextUrl}>; rel=\"next\"";
        }

        if ($page > 1) {
            $prevArgs = array_merge($baseArgs, ['page' => $page - 1]);
            $prevUrl  = $this->normalizeArrayQueryArgs(add_query_arg($prevArgs, $baseUrl));
            $links[]  = "<{$prevUrl}>; rel=\"prev\"";
        }

        if (!empty($links)) {
            $response->header('Link', implode(', ', $links));
        }
    }

    /**
     * Normalize indexed array query params to bare-bracket notation.
     *
     * http_build_query() produces indexed brackets: key%5B0%5D=a&key%5B1%5D=b.
     * WP-REST convention is bare brackets: key%5B%5D=a&key%5B%5D=b.
     */
    private function normalizeArrayQueryArgs(string $url): string
    {
        return (string) preg_replace('/%5B[0-9]+%5D/i', '%5B%5D', $url);
    }

    /**
     * Validate and resolve the ?timezone= query param.
     *
     * Returns the validated timezone string when valid and present, null when absent/empty,
     * or a WP_Error (400) when the value is present but not a valid IANA timezone.
     *
     * Shared between get_items() and get_item() so both routes apply the same guard.
     *
     * @return string|null|WP_Error
     */
    private function resolveOutputTimezone(WP_REST_Request $request): string|null|\WP_Error
    {
        $rawTimezone = $request->get_param('timezone');
        if ($rawTimezone === null || $rawTimezone === '') {
            return null;
        }

        try {
            new \DateTimeZone($rawTimezone);
        } catch (\Throwable) {
            return ErrorFactory::custom(
                'rest_invalid_timezone',
                "Invalid IANA timezone: {$rawTimezone}",
                400,
            );
        }

        return $rawTimezone;
    }

    /**
     * Strip only meta-keys that must NOT reach the repo.
     *
     * Keys passed through to the repo:
     *   __booking_subquery — handled by ReservationRepository::buildRestQuery()
     *
     * Keys stripped (response-time hints):
     *   __output_timezone — extracted separately for response conversion
     *
     * @param array<string, mixed> $criteria
     * @return array<string, mixed>
     */
    private function stripTimezoneMetaCriteria(array $criteria): array
    {
        return array_filter(
            $criteria,
            static fn (string $key): bool => $key !== '__output_timezone',
            ARRAY_FILTER_USE_KEY,
        );
    }

    /**
     * Apply the response pipeline (FieldGate → Embed → FieldsTrim).
     *
     * Embed providers are passed from the $embedProviders constructor parameter so that
     * _embed=true requests trigger actual resolution. See BLOCKER 7 — M4 round-1 review.
     *
     * @param array<int, array<string, mixed>> $items
     * @return array<int, array<string, mixed>>
     */
    private function applyPipeline(array $items, mixed $request): array
    {
        $ctx = new PipelineContext(
            capChecker: $this->capChecker->asClosure(),
            providers: $this->embedProviders,
        );
        return $this->pipeline->apply($items, $this->get_item_schema(), $request, $ctx);
    }

    /** @return array<string, mixed> */
    private function collection_args(): array
    {
        return [
            'page'           => ['type' => 'integer', 'default' => 1,  'minimum' => 1],
            'per_page'       => ['type' => 'integer', 'default' => 10, 'minimum' => 1, 'maximum' => 100],
            'from'           => ['type' => 'string', 'format' => 'date-time'],
            'to'             => ['type' => 'string', 'format' => 'date-time'],
            'date'           => ['type' => 'string', 'format' => 'date'],
            'employee_id'    => ['type' => 'integer'],
            'service_id'     => ['type' => 'integer'],
            'location_id'    => ['type' => 'integer'],
            'booking_id'     => ['type' => 'integer'],
            'booking_status' => ['type' => ['string', 'array'], 'items' => ['type' => 'string']],
            'timezone'       => ['type' => 'string'],
            'context'        => ['type' => 'string', 'enum' => ['view', 'edit', 'embed'], 'default' => 'view'],
        ];
    }
}
