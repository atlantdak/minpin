<?php
// src/WordPress/Preferences/PreferencesController.php
declare(strict_types=1);

namespace MinPin\WordPress\Preferences;

use WP_REST_Request;
use WP_REST_Response;

final class PreferencesController
{
    public function __construct(private readonly UserPreferencesRepository $repo) {}

    public function register_routes(): void
    {
        \register_rest_route('minpin/v1', '/admin/preferences', [
            [
                'methods' => 'GET',
                'callback' => [$this, 'get'],
                'permission_callback' => [$this, 'permission'],
            ],
            [
                'methods' => 'PATCH',
                'callback' => [$this, 'patch'],
                'permission_callback' => [$this, 'permission'],
            ],
        ]);
    }

    public function permission(): bool
    {
        return \is_user_logged_in() && \current_user_can('read');
    }

    public function get(WP_REST_Request $req): WP_REST_Response
    {
        $userId = \get_current_user_id();
        return new WP_REST_Response($this->repo->get($userId), 200);
    }

    public function patch(WP_REST_Request $req): WP_REST_Response
    {
        $userId = \get_current_user_id();
        $patch = (array) $req->get_json_params();

        try {
            $merged = $this->repo->update($userId, $patch);
            return new WP_REST_Response($merged, 200);
        } catch (\InvalidArgumentException $e) {
            return new WP_REST_Response([
                'code' => 'invalid_params',
                'message' => $e->getMessage(),
            ], 400);
        }
    }
}
