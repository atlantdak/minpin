<?php
// src/WordPress/Activity/ActivityController.php
declare(strict_types=1);

namespace MinPin\WordPress\Activity;

use MinPin\Modules\Appointment\Scope\BookingScope;
use MinPin\Modules\Appointment\Scope\BookingScopeSource;
use MinPin\WordPress\Preferences\UserPreferencesRepository;
use WP_REST_Request;
use WP_REST_Response;

/**
 * GET /minpin/v1/admin/activity — the bell's feed.
 * POST /minpin/v1/admin/activity/read — mark items read.
 *
 * A viewer whose scope has locations (a branch manager) gets the events of the bookings in scope;
 * any other scoped viewer an empty feed. Marking items read updates the viewer's own state.
 *
 * Payment events need minpin_read_payments: without it the type is absent from the items, the
 * unread count, the history and `types`, which the bell's settings are drawn from.
 *
 * @see /wp-content/plugins/minpin/.superpowers/sdd/2026-09-13-admin-stage2-owner-fixes/task-4-brief.md
 */
final class ActivityController
{
    private const READ_CAP = 'minpin_read_bookings';
    private const READ_PAYMENTS_CAP = 'minpin_read_payments';
    /** The bell's window and the page's unread horizon are the same number. */
    private const WINDOW_DAYS = ActivityFeed::UNREAD_HORIZON_DAYS;

    public function __construct(
        private readonly ActivityEventsQuery $eventsQuery,
        private readonly ActivityStateRepository $stateRepo,
        private readonly UserPreferencesRepository $preferencesRepo,
        private readonly ?BookingScopeSource $scope = null,
    ) {
    }

    public function register_routes(): void
    {
        \register_rest_route('minpin/v1', '/admin/activity', [
            [
                'methods' => 'GET',
                'callback' => [$this, 'get'],
                'permission_callback' => [$this, 'permission'],
            ],
        ]);

        \register_rest_route('minpin/v1', '/admin/activity/read', [
            [
                'methods' => 'POST',
                'callback' => [$this, 'markRead'],
                'permission_callback' => [$this, 'permission'],
            ],
        ]);

        \register_rest_route('minpin/v1', '/admin/activity/history', [
            [
                'methods' => 'GET',
                'callback' => [$this, 'history'],
                'permission_callback' => [$this, 'permission'],
            ],
        ]);
    }

    public function permission(): bool
    {
        return \is_user_logged_in() && \current_user_can(self::READ_CAP);
    }

    public function get(WP_REST_Request $req): WP_REST_Response
    {
        $userId = \get_current_user_id();
        return new WP_REST_Response($this->buildPayload($userId), 200);
    }

    public function markRead(WP_REST_Request $req): WP_REST_Response
    {
        $userId = \get_current_user_id();
        $body = (array) $req->get_json_params();

        if (!empty($body['all'])) {
            $this->stateRepo->markAll($userId);
        } else {
            $keys = [];

            if (!empty($body['keys']) && is_array($body['keys'])) {
                $keys = array_merge($keys, ActivityFeed::sanitizeRequestedKeys($body['keys']));
            }

            if (!empty($body['booking_ids']) && is_array($body['booking_ids'])) {
                $bookingIds = ActivityFeed::sanitizeRequestedBookingIds($body['booking_ids']);
                $keys = array_merge($keys, ActivityFeed::expandBookingIdsToKeys($bookingIds));
            }

            $this->stateRepo->markKeys($userId, $keys);
        }

        return new WP_REST_Response($this->buildPayload($userId), 200);
    }

    /**
     * GET /minpin/v1/admin/activity/history — paginated, full-history
     * (read AND unread, no 30-day window) feed for the bell's "view all"
     * page. Same subscribed-type filtering as the bell itself, pushed down
     * into the SQL layer (ActivityEventsQuery::countEvents()/
     * fetchEventsPage()) instead of ActivityFeed::buildPayload()'s
     * in-PHP filter, since pagination has to happen in SQL.
     */
    public function history(WP_REST_Request $req): WP_REST_Response
    {
        $userId = \get_current_user_id();
        [$page, $perPage] = ActivityFeed::sanitizePagination(
            $req->get_param('page'),
            $req->get_param('per_page'),
        );

        $scope = $this->feedScope();
        if ($scope === null) {
            $total = 0;
            $events = [];
        } else {
            $types = $this->subscribedTypes($userId);
            $total = $this->eventsQuery->countEvents($types, $scope);
            $offset = ($page - 1) * $perPage;
            $events = $this->eventsQuery->fetchEventsPage($types, $perPage, $offset, $scope);
        }
        $state = $this->stateRepo->getState($userId);

        $payload = ActivityFeed::buildHistoryPayload(
            $events,
            $state,
            $page,
            $perPage,
            $total,
            ActivityFeed::horizonCutoffGmt(),
        );

        return new WP_REST_Response($payload, 200);
    }

    /** @return array{unread_count:int, types: array<string,bool>, items: array} */
    private function buildPayload(int $userId): array
    {
        $types = $this->readableTypes($userId);

        $scope = $this->feedScope();
        $events = $scope === null ? [] : $this->eventsQuery->fetchEvents(self::WINDOW_DAYS, array_keys($types), $scope);
        $state = $this->stateRepo->getState($userId);

        $payload = ActivityFeed::buildPayload($events, $types, $state);
        if ($scope !== null) {
            $payload['items'] = $this->eventsQuery->withDetails($payload['items'], $scope);
        }

        return $payload;
    }

    /** The scope the events are read by; null when the viewer gets none. */
    private function feedScope(): ?BookingScope
    {
        $scope = $this->scope?->current() ?? BookingScope::denyAll();

        return $scope->isUnrestricted() || $scope->locationIds() !== [] ? $scope : null;
    }

    /**
     * The viewer's subscriptions, limited to the types their capabilities open.
     *
     * @return array<string, bool>
     */
    private function readableTypes(int $userId): array
    {
        $prefs = $this->preferencesRepo->get($userId);
        $types = is_array($prefs['activityTypes'] ?? null) ? $prefs['activityTypes'] : [];

        return \current_user_can(self::READ_PAYMENTS_CAP)
            ? $types
            : array_diff_key($types, array_flip(ActivityFeed::PAYMENT_TYPES));
    }

    /** Type names the user is subscribed to, e.g. ['booking_new', 'booking_paid']. */
    private function subscribedTypes(int $userId): array
    {
        $subscribed = $this->readableTypes($userId);

        return array_values(array_filter(
            array_keys($subscribed),
            static fn (string $type): bool => !empty($subscribed[$type])
        ));
    }
}
