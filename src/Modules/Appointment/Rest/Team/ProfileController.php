<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Team;

use MinPin\Modules\Appointment\Team\OwnProfile;
use MinPin\WordPress\Rest\CapChecker;
use MinPin\WordPress\Rest\ErrorFactory;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;

/**
 * The account of the signed-in user. No route takes a user id: there is nobody else to name.
 *
 * Routes:
 *   GET    /minpin/v1/profile
 *   PUT    /minpin/v1/profile                 {name}
 *   POST   /minpin/v1/profile/email           {email}   — sends a link to the new address
 *   DELETE /minpin/v1/profile/email                     — forgets the new address
 *   POST   /minpin/v1/profile/email/confirm   {key}     — the key from that link
 *   POST   /minpin/v1/profile/password        {current_password, new_password}
 *   DELETE /minpin/v1/profile/sessions                  — every session but this one
 */
final class ProfileController extends WP_REST_Controller
{
    /** Same as the screen: CoreShellContributor. */
    private const CAP = 'minpin_view_dashboard';

    public function __construct(
        private readonly OwnProfile $profile,
        private readonly CapChecker $capChecker,
    ) {
        $this->namespace = 'minpin/v1';
        $this->rest_base = 'profile';
    }

    public function register_routes(): void
    {
        $endpoint = fn (string $method, \Closure $do, string ...$texts): array => [
            'methods'             => $method,
            'callback'            => static function (WP_REST_Request $request) use ($do, $texts): WP_REST_Response|WP_Error {
                $result = $do(...array_map(static fn (string $name): string => (string) $request->get_param($name), $texts));

                return $result instanceof WP_Error ? $result : new WP_REST_Response($result, 200);
            },
            'permission_callback' => [$this, 'permission_callback'],
            'args'                => array_fill_keys($texts, ['type' => 'string', 'required' => true, 'maxLength' => 4096]),
        ];

        register_rest_route($this->namespace, '/profile', [
            $endpoint('GET', $this->profile->get(...)),
            $endpoint('PUT, PATCH', $this->profile->rename(...), 'name'),
        ]);
        register_rest_route($this->namespace, '/profile/email', [
            $endpoint('POST', $this->profile->requestEmail(...), 'email'),
            $endpoint('DELETE', $this->profile->cancelEmail(...)),
        ]);
        register_rest_route($this->namespace, '/profile/email/confirm', [$endpoint('POST', $this->profile->confirmEmail(...), 'key')]);
        register_rest_route($this->namespace, '/profile/password', [
            $endpoint('POST', $this->profile->changePassword(...), 'current_password', 'new_password'),
        ]);
        register_rest_route($this->namespace, '/profile/sessions', [$endpoint('DELETE', $this->profile->endOtherSessions(...))]);
    }

    public function permission_callback(): bool|WP_Error
    {
        return $this->capChecker->can(self::CAP) ? true : ErrorFactory::insufficientCapability(self::CAP);
    }
}
