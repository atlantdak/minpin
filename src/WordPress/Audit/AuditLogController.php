<?php

declare(strict_types=1);

namespace MinPin\WordPress\Audit;

use MinPin\Modules\Appointment\Scope\UnscopedSurfaceGate;
use MinPin\WordPress\Rest\CapChecker;
use MinPin\WordPress\Rest\SiteDay;
use WP_REST_Request;
use WP_REST_Response;

/**
 * GET /minpin/v1/admin/audit-log          one page of the log, newest first
 * GET /minpin/v1/admin/audit-log/filters  the authors, objects and actions that are in it
 *
 * The log names every branch's bookings and staff and cannot be narrowed to a location, so a viewer
 * with a booking scope is refused even when somebody gave them the capability.
 */
final class AuditLogController
{
    public const CAP = 'minpin_view_audit_log';

    private const NAME = '/^[a-z0-9_-]{1,50}$/';

    public function __construct(
        private readonly AuditLogQuery $log,
        private readonly CapChecker $capChecker,
        private readonly ?\DateTimeZone $siteZone = null,
    ) {
    }

    public function register_routes(): void
    {
        $name = ['type' => 'string', 'pattern' => '^[a-z0-9_-]{1,50}$'];
        $date = ['type' => 'string', 'pattern' => SiteDay::PATTERN];
        register_rest_route('minpin/v1', '/admin/audit-log', [
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'items'],
                'permission_callback' => [$this, 'permission'],
                'args'                => [
                    'page'        => ['type' => 'integer', 'default' => 1, 'minimum' => 1],
                    'per_page'    => ['type' => 'integer', 'default' => 25, 'minimum' => 1, 'maximum' => 100],
                    // A WordPress user id, "customer" or "system".
                    'author'      => ['type' => 'string', 'pattern' => '^(\d+|customer|system)$'],
                    'entity_type' => $name,
                    'action'      => $name,
                    // Whole days in the site's time zone, both included.
                    'from'        => $date,
                    'to'          => $date,
                ],
            ],
        ]);
        register_rest_route('minpin/v1', '/admin/audit-log/filters', [
            ['methods' => 'GET', 'callback' => [$this, 'filters'], 'permission_callback' => [$this, 'permission']],
        ]);
    }

    public function permission(): bool
    {
        return is_user_logged_in()
            && $this->capChecker->can(self::CAP)
            && !(new UnscopedSurfaceGate($this->capChecker))->isScopedUser();
    }

    public function items(WP_REST_Request $request): WP_REST_Response
    {
        $page    = max(1, (int) ($request->get_param('page') ?? 1));
        $perPage = max(1, min(100, (int) ($request->get_param('per_page') ?? 25)));
        $filters = $this->criteria($request);
        $total   = $this->log->count($filters);

        return new WP_REST_Response([
            'items'       => array_map(AuditLogPresenter::item(...), $this->log->page($filters, $page, $perPage)),
            'page'        => $page,
            'per_page'    => $perPage,
            'total'       => $total,
            'total_pages' => max(1, (int) ceil($total / $perPage)),
        ], 200);
    }

    public function filters(): WP_REST_Response
    {
        $choices = $this->log->choices();
        $names   = [];
        if ($choices['user_ids'] !== []) {
            foreach (get_users(['include' => $choices['user_ids'], 'fields' => ['ID', 'display_name'], 'blog_id' => 0]) as $user) {
                $names[(int) $user->ID] = (string) $user->display_name;
            }
        }
        $authors = array_map(
            fn (int $id): array => ['id' => $id, 'name' => $names[$id] ?? ($this->log->storedName($id) ?: '#' . $id)],
            $choices['user_ids'],
        );
        usort($authors, static fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));

        return new WP_REST_Response([
            'authors'      => $authors,
            'entity_types' => $choices['entity_types'],
            'actions'      => $choices['actions'],
        ], 200);
    }

    /** @return array<string, int|string> AuditLogQuery filters */
    private function criteria(WP_REST_Request $request): array
    {
        $out    = [];
        $author = (string) $request->get_param('author');
        if (ctype_digit($author)) {
            $out = ['actor_type' => 'user', 'user_id' => (int) $author];
        } elseif (in_array($author, ['customer', 'system'], true)) {
            $out = ['actor_type' => $author];
        }
        foreach (['entity_type', 'action'] as $name) {
            $value = $request->get_param($name);
            if (is_string($value) && preg_match(self::NAME, $value) === 1) {
                $out[$name] = $value;
            }
        }
        $from = SiteDay::startGmt($request->get_param('from'), 0, $this->siteZone);
        $to   = SiteDay::startGmt($request->get_param('to'), 1, $this->siteZone);

        return $out + array_filter(['from_gmt' => $from, 'before_gmt' => $to]);
    }
}
