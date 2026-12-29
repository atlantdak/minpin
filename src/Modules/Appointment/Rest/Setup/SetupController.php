<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Setup;

use MinPin\Modules\Appointment\Setup\SetupDocs;
use MinPin\Modules\Appointment\Setup\SiteSetup;
use MinPin\WordPress\Rest\CapChecker;
use MinPin\WordPress\Rest\ErrorFactory;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * GET  /minpin/v1/setup — the request for the AI.
 * POST /minpin/v1/setup/plan  — checks a setup file and says what it would create. Changes nothing.
 * POST /minpin/v1/setup/apply — creates it.
 *
 * Both take {"setup": …}: the text of the file, or the object in it.
 */
final class SetupController extends WP_REST_Controller
{
    public const CAP = 'minpin_manage_settings';

    /** @param \Closure(): SiteSetup $setup */
    public function __construct(
        private readonly CapChecker $capChecker,
        private readonly \Closure $setup,
    ) {
        $this->namespace = 'minpin/v1';
        $this->rest_base = 'setup';
    }

    public function register_routes(): void
    {
        $routes = [
            ''       => [WP_REST_Server::READABLE, 'prompt'],
            '/plan'  => [WP_REST_Server::CREATABLE, 'plan'],
            '/apply' => [WP_REST_Server::CREATABLE, 'apply'],
        ];
        foreach ($routes as $path => [$methods, $callback]) {
            register_rest_route($this->namespace, '/' . $this->rest_base . $path, [
                [
                    'methods'             => $methods,
                    'callback'            => [$this, $callback],
                    'permission_callback' => [$this, 'permission_callback'],
                ],
            ]);
        }
    }

    public function permission_callback(): bool|WP_Error
    {
        return $this->capChecker->can(self::CAP) ? true : ErrorFactory::insufficientCapability(self::CAP);
    }

    public function prompt(): WP_REST_Response
    {
        return new WP_REST_Response(['prompt' => SetupDocs::prompt()], 200);
    }

    /** A file with mistakes is an answer too: they are in `errors`. */
    public function plan(WP_REST_Request $request): WP_REST_Response
    {
        return new WP_REST_Response(($this->setup)()->plan($request->get_param('setup') ?? ''), 200);
    }

    public function apply(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $done = ($this->setup)()->apply($request->get_param('setup') ?? '');

        return $done instanceof WP_Error ? $done : new WP_REST_Response($done, 200);
    }
}
