<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Team;

use MinPin\Modules\Appointment\Team\RoleGuide;
use MinPin\Modules\Appointment\Team\TeamAccounts;
use MinPin\Modules\Appointment\Team\TeamRights;
use MinPin\Modules\Appointment\Team\TeamRoles;
use MinPin\WordPress\Rest\CapChecker;
use MinPin\WordPress\Rest\ErrorFactory;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Team and access. Site administrators who may also promote users, on every method.
 *
 * Routes:
 *   GET    /minpin/v1/team/roles                     — the roles, who may give them, what each can do
 *   GET    /minpin/v1/team/members?page=&search=     — users of this site with a MinPin role
 *   POST   /minpin/v1/team/members  {name, email, role} — invites a new person
 *   GET    /minpin/v1/team/users?search=             — any users of this site, to give a role to
 *   PUT    /minpin/v1/team/members/{id}  {role}      — gives the role in place of the present MinPin one
 *   DELETE /minpin/v1/team/members/{id}?outcome=     — takes it away; `outcome` is `after_removal` as shown
 *   GET    /minpin/v1/team/users/{id}                — one user of this site
 *   PUT    /minpin/v1/team/users/{id}  {name, email} — changes the account; both are optional
 *   POST   /minpin/v1/team/users/{id}/password-link  — emails a link to choose a password
 *   DELETE /minpin/v1/team/users/{id}/sessions       — signs the person out everywhere
 */
final class TeamController extends WP_REST_Controller
{
    private const CAPS = ['manage_options', 'promote_users'];

    public function __construct(
        private readonly TeamRoles $team,
        private readonly TeamAccounts $accounts,
        private readonly TeamRights $rights,
        private readonly CapChecker $capChecker,
    ) {
        $this->namespace = 'minpin/v1';
        $this->rest_base = 'team';
    }

    public function register_routes(): void
    {
        $endpoint = fn (string $method, string $callback, array $args = []): array => [
            'methods'             => $method,
            'callback'            => [$this, $callback],
            'permission_callback' => [$this, 'permission_callback'],
            'args'                => $args,
        ];
        $read = static fn (string $callback, array $args = []): array => $endpoint(WP_REST_Server::READABLE, $callback, $args);
        $text = ['type' => 'string', 'maxLength' => 250];

        register_rest_route($this->namespace, '/team/roles', [$read('get_roles')]);
        register_rest_route($this->namespace, '/team/members', [
            $read('get_members', [
                'page'   => ['type' => 'integer', 'default' => 1, 'minimum' => 1],
                'search' => ['type' => 'string', 'default' => '', 'maxLength' => 100],
            ]),
            $endpoint('POST', 'invite', [
                'name'  => $text + ['required' => true],
                'email' => $text + ['required' => true],
                'role'  => ['type' => 'string', 'required' => true, 'enum' => RoleGuide::teamRoles()],
            ]),
        ]);
        register_rest_route($this->namespace, '/team/users', [
            $read('get_users', ['search' => ['type' => 'string', 'required' => true, 'maxLength' => 100]]),
        ]);
        register_rest_route($this->namespace, '/team/members/(?P<id>\d+)', [
            $endpoint('PUT', 'put_member', ['role' => ['type' => 'string', 'required' => true, 'enum' => RoleGuide::teamRoles()]]),
            $endpoint(WP_REST_Server::DELETABLE, 'delete_member', [
                'outcome' => ['type' => 'string', 'required' => true, 'enum' => ['other_roles', 'subscriber', 'no_role']],
            ]),
        ]);
        register_rest_route($this->namespace, '/team/users/(?P<id>\d+)', [
            $read('get_user'),
            $endpoint('PUT, PATCH', 'update_user', ['name' => $text, 'email' => $text]),
        ]);
        register_rest_route($this->namespace, '/team/users/(?P<id>\d+)/password-link', [$endpoint('POST', 'send_password_link')]);
        register_rest_route($this->namespace, '/team/users/(?P<id>\d+)/sessions', [$endpoint(WP_REST_Server::DELETABLE, 'end_sessions')]);
    }

    public function permission_callback(): bool|WP_Error
    {
        foreach (self::CAPS as $cap) {
            if (!$this->capChecker->can($cap)) {
                return ErrorFactory::insufficientCapability($cap);
            }
        }

        return true;
    }

    public function get_roles(): WP_REST_Response
    {
        $assignable = $this->rights->assignable();

        return new WP_REST_Response([
            'roles'  => array_map(
                static fn (array $role): array => $role + ['assignable' => in_array($role['key'], $assignable, true)],
                RoleGuide::roles(),
            ),
            'groups' => RoleGuide::groups(),
            'can'    => ['invite' => $this->accounts->canInvite(), 'search' => $this->team->canSearchMembers()],
        ], 200);
    }

    public function get_members(WP_REST_Request $request): WP_REST_Response
    {
        return new WP_REST_Response($this->team->members(max(1, (int) $request->get_param('page')), (string) $request->get_param('search')), 200);
    }

    public function get_users(WP_REST_Request $request): WP_REST_Response
    {
        return new WP_REST_Response(['items' => $this->team->search((string) $request->get_param('search'))], 200);
    }

    public function put_member(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        return self::answer($this->team->give(self::userId($request), (string) $request->get_param('role')));
    }

    public function delete_member(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        return self::answer($this->team->takeAway(self::userId($request), (string) $request->get_param('outcome')));
    }

    public function invite(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $result = $this->accounts->invite(
            (string) $request->get_param('name'),
            (string) $request->get_param('email'),
            (string) $request->get_param('role'),
        );

        return $result instanceof WP_Error ? $result : new WP_REST_Response($result, 201);
    }

    public function get_user(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        return self::answer($this->accounts->get(self::userId($request)));
    }

    public function update_user(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $text = static fn (string $name): ?string => $request->get_param($name) === null ? null : (string) $request->get_param($name);

        return self::answer($this->accounts->update(self::userId($request), $text('name'), $text('email')));
    }

    public function send_password_link(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        return self::answer($this->accounts->sendPasswordLink(self::userId($request)) ?? ['sent' => true]);
    }

    public function end_sessions(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        return self::answer($this->accounts->endSessions(self::userId($request)) ?? ['ended' => true]);
    }

    /** From the address alone: get_param() would let an `id` in the body name another user. */
    private static function userId(WP_REST_Request $request): int
    {
        return (int) ($request->get_url_params()['id'] ?? 0);
    }

    /** @param array<string, mixed>|WP_Error $result */
    private static function answer(array|WP_Error $result): WP_REST_Response|WP_Error
    {
        return $result instanceof WP_Error ? $result : new WP_REST_Response($result, 200);
    }
}
