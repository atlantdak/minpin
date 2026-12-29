<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Settings;

use MinPin\WordPress\Audit\AuditTrail;
use MinPin\WordPress\Rest\CapChecker;
use MinPin\WordPress\Rest\ErrorFactory;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Hierarchical settings controller for minpin/v1.
 *
 * Routes:
 *   GET  /minpin/v1/settings                    — visible groups: `groups` (ids) and
 *                                                `schema` (field descriptions of the
 *                                                groups that describe themselves)
 *   GET  /minpin/v1/settings/{group}             — read group (flat values)
 *   PUT  /minpin/v1/settings/{group}             — write group (partial values)
 *   GET  /minpin/v1/settings/{group}/{child}     — read child
 *   PUT  /minpin/v1/settings/{group}/{child}     — write child
 *
 * The core groups (booking, emails, form, developer) have no children:
 * supportsChildren() is false, so child routes answer 404 minpin_no_children.
 * The /{group}/{child} mechanism stays for add-on groups registered through
 * the minpin_settings_groups filter.
 */
class SettingsController extends WP_REST_Controller
{
    public function __construct(
        private readonly SettingsGroupRegistry $registry,
        private readonly CapChecker $capChecker,
    ) {
        $this->namespace = 'minpin/v1';
        $this->rest_base = 'settings';
    }

    public function register_routes(): void
    {
        // GET /minpin/v1/settings
        register_rest_route($this->namespace, '/' . $this->rest_base, [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'get_index'],
                'permission_callback' => '__return_true',
            ],
        ]);

        // GET|PUT /minpin/v1/settings/{group}
        register_rest_route($this->namespace, '/' . $this->rest_base . '/(?P<group>[a-zA-Z0-9_\-]+)', [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'get_group'],
                'permission_callback' => [$this, 'permission_callback_read_group'],
            ],
            [
                'methods'             => 'PUT',
                'callback'            => [$this, 'put_group'],
                'permission_callback' => [$this, 'permission_callback_write_group'],
            ],
        ]);

        // GET|PUT /minpin/v1/settings/{group}/{child}
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/(?P<group>[a-zA-Z0-9_\-]+)/(?P<child>[a-zA-Z0-9_\-]+)',
            [
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [$this, 'get_child'],
                    'permission_callback' => [$this, 'permission_callback_read_child'],
                ],
                [
                    'methods'             => 'PUT',
                    'callback'            => [$this, 'put_child'],
                    'permission_callback' => [$this, 'permission_callback_write_child'],
                ],
            ]
        );
    }

    // -------------------------------------------------------------------------
    // Index
    // -------------------------------------------------------------------------

    public function get_index(WP_REST_Request $request): WP_REST_Response
    {
        $visible = [];
        $schema  = [];
        foreach ($this->registry->all() as $handler) {
            $cap = $handler->readCap(null);
            if ($cap !== null && !$this->capChecker->can($cap)) {
                continue;
            }
            $visible[] = $handler->groupId();
            // Groups without a description (older add-ons) appear only in `groups`.
            // describeArray(), not describe()->toArray(): it carries read_only
            // for the current user.
            if ($handler instanceof DescribedGroupHandlerInterface) {
                $schema[] = $handler->describeArray();
            }
        }
        return new WP_REST_Response(['groups' => $visible, 'schema' => $schema], 200);
    }

    // -------------------------------------------------------------------------
    // Group endpoints
    // -------------------------------------------------------------------------

    public function get_group(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $handler = $this->resolveHandler($request->get_param('group'));
        if ($handler instanceof WP_Error) {
            return $handler;
        }
        return new WP_REST_Response($handler->read(null), 200);
    }

    public function put_group(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $handler = $this->resolveHandler($request->get_param('group'));
        if ($handler instanceof WP_Error) {
            return $handler;
        }
        $payload = $this->payload($request);
        if ($payload instanceof WP_Error) {
            return $payload;
        }
        $result = $handler->write(null, $payload, $request);
        if ($result instanceof WP_Error) {
            return $result;
        }
        if (!$handler instanceof AbstractFieldGroupHandler) {
            // An add-on's own handler does not say which fields it changed.
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- The constant starts with minpin_.
            do_action(AuditTrail::SETTINGS_CHANGED, $handler->groupId(), []);
        }
        return new WP_REST_Response($result, 200);
    }

    // -------------------------------------------------------------------------
    // Child endpoints
    // -------------------------------------------------------------------------

    public function get_child(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $handler = $this->resolveHandler($request->get_param('group'));
        if ($handler instanceof WP_Error) {
            return $handler;
        }
        if (!$handler->supportsChildren()) {
            return ErrorFactory::custom('minpin_no_children', 'This settings group does not support child resources.', 404);
        }
        try {
            $data = $handler->read((string) $request->get_param('child'));
        } catch (\RuntimeException $e) {
            // An add-on group's handler throws RuntimeException to signal
            // "unknown child id" (core groups have no children).
            return ErrorFactory::custom('minpin_unknown_child', $e->getMessage(), 404);
        }
        return new WP_REST_Response($data, 200);
    }

    public function put_child(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $handler = $this->resolveHandler($request->get_param('group'));
        if ($handler instanceof WP_Error) {
            return $handler;
        }
        if (!$handler->supportsChildren()) {
            return ErrorFactory::custom('minpin_no_children', 'This settings group does not support child resources.', 404);
        }
        $payload = $this->payload($request);
        if ($payload instanceof WP_Error) {
            return $payload;
        }
        $result = $handler->write((string) $request->get_param('child'), $payload, $request);
        if ($result instanceof WP_Error) {
            return $result;
        }
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- The constant starts with minpin_.
        do_action(AuditTrail::SETTINGS_CHANGED, $handler->groupId() . '/' . $request->get_param('child'), []);
        return new WP_REST_Response($result, 200);
    }

    // -------------------------------------------------------------------------
    // Permission callbacks
    // -------------------------------------------------------------------------

    public function permission_callback_read_group(WP_REST_Request $request): bool|WP_Error
    {
        $handler = $this->registry->get((string) $request->get_param('group'));
        if ($handler === null) {
            // Let the endpoint handler return 404; don't block here.
            return true;
        }
        $cap = $handler->readCap(null);
        if ($cap === null) {
            return true;
        }
        if (!$this->capChecker->can($cap)) {
            return ErrorFactory::insufficientCapability($cap);
        }
        return true;
    }

    public function permission_callback_write_group(WP_REST_Request $request): bool|WP_Error
    {
        $handler = $this->registry->get((string) $request->get_param('group'));
        if ($handler === null) {
            return true;
        }
        $cap = $handler->writeCap(null);
        if (!$this->capChecker->can($cap)) {
            return ErrorFactory::insufficientCapability($cap);
        }
        return true;
    }

    public function permission_callback_read_child(WP_REST_Request $request): bool|WP_Error
    {
        $handler = $this->registry->get((string) $request->get_param('group'));
        if ($handler === null) {
            return true;
        }
        $childId = (string) $request->get_param('child');
        $cap     = $handler->readCap($childId);
        if ($cap === null) {
            return true;
        }
        if (!$this->capChecker->can($cap)) {
            return ErrorFactory::insufficientCapability($cap);
        }
        return true;
    }

    public function permission_callback_write_child(WP_REST_Request $request): bool|WP_Error
    {
        $handler = $this->registry->get((string) $request->get_param('group'));
        if ($handler === null) {
            return true;
        }
        $childId = (string) $request->get_param('child');
        $cap     = $handler->writeCap($childId);
        if (!$this->capChecker->can($cap)) {
            return ErrorFactory::insufficientCapability($cap);
        }
        return true;
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /**
     * The JSON body as the values map. No body → []. A scalar body (5, "x",
     * true) is rejected here: handlers take an array, and a TypeError would
     * surface as a 500.
     *
     * @return array<string|int, mixed>|WP_Error
     */
    private function payload(WP_REST_Request $request): array|WP_Error
    {
        $json = $request->get_json_params() ?? [];
        if (is_array($json)) {
            return $json;
        }

        return ErrorFactory::custom(
            'minpin_invalid_settings',
            __('Send a JSON object.', 'minpin'),
            400,
            // An empty JSON object, the same shape as the per-key errors map.
            ['errors' => new \stdClass()],
        );
    }

    private function resolveHandler(mixed $groupId): GroupHandlerInterface|WP_Error
    {
        $handler = $this->registry->get((string) $groupId);
        if ($handler === null) {
            return ErrorFactory::custom('minpin_settings_group_not_found', sprintf('Unknown settings group: %s', $groupId), 404);
        }
        return $handler;
    }

    public function get_item_schema(): array
    {
        return [];
    }
}
