<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Emails;

use MinPin\Core\Security\RateLimiter;
use MinPin\Modules\Appointment\Rest\Settings\AbstractFieldGroupHandler;
use MinPin\WordPress\Rest\CapChecker;
use MinPin\WordPress\Rest\ErrorFactory;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Tools of the "Customer emails" settings. Nothing here saves a setting.
 *
 * Routes (admin only):
 *   GET  /minpin/v1/emails/catalog — the emails, their placeholders, the ready styles
 *   POST /minpin/v1/emails/preview — an email with unsaved settings; the HTML comes
 *                                   inside JSON and is meant for a sandboxed iframe
 *   POST /minpin/v1/emails/test    — sends that email to one address
 */
final class EmailToolsController extends WP_REST_Controller
{
    /** Anyone who may send tests can send any words to any address: only site administrators. */
    private const TEST_CAP = 'manage_options';

    private const PREVIEWS_PER_MINUTE = 120;

    private const TESTS_PER_TEN_MINUTES = 5;

    private const TESTS_PER_DAY = 30;

    public function __construct(
        private readonly EmailPreviewService $emails,
        private readonly EmailCatalogPresenter $catalog,
        private readonly CapChecker $capChecker,
        private readonly RateLimiter $rateLimiter,
    ) {
        $this->namespace = 'minpin/v1';
        $this->rest_base = 'emails';
    }

    public function register_routes(): void
    {
        // email, to and values are checked in the callbacks, which answer with minpin_* errors.
        $flag = ['type' => 'boolean', 'default' => false];

        register_rest_route($this->namespace, '/' . $this->rest_base . '/catalog', [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'get_catalog'],
                'permission_callback' => [$this, 'permission_callback_manage'],
            ],
        ]);

        register_rest_route($this->namespace, '/' . $this->rest_base . '/preview', [
            [
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'preview'],
                'permission_callback' => [$this, 'permission_callback_manage'],
                'args'                => ['annotate' => $flag, 'dark' => $flag],
            ],
        ]);

        register_rest_route($this->namespace, '/' . $this->rest_base . '/test', [
            [
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'send_test'],
                'permission_callback' => [$this, 'permission_callback_test'],
            ],
        ]);
    }

    public function permission_callback_manage(): bool|WP_Error
    {
        return $this->require(AbstractFieldGroupHandler::CAP);
    }

    public function permission_callback_test(): bool|WP_Error
    {
        return $this->require(self::TEST_CAP);
    }

    public function get_catalog(): WP_REST_Response
    {
        return new WP_REST_Response($this->catalog->toArray(), 200);
    }

    public function preview(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $limited = $this->limit('email_preview', self::PREVIEWS_PER_MINUTE, 60);
        if ($limited !== null) {
            return $limited;
        }
        $key = $this->emailKey($request);
        if ($key instanceof WP_Error) {
            return $key;
        }
        $draft = $this->draft($request);
        if ($draft instanceof WP_Error) {
            return $draft;
        }

        return new WP_REST_Response($this->emails->preview(
            $key,
            $draft,
            annotate: $request->get_param('annotate') === true,
            dark: $request->get_param('dark') === true,
        ), 200);
    }

    public function send_test(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $key = $this->emailKey($request, isEmail: true);
        if ($key instanceof WP_Error) {
            return $key;
        }
        $to = $this->address($request->get_param('to'));
        if ($to === null) {
            return ErrorFactory::custom(
                'minpin_invalid_email_address',
                __('This doesn’t look like an email address.', 'minpin'),
                400,
            );
        }
        $draft = $this->draft($request);
        if ($draft instanceof WP_Error) {
            return $draft;
        }

        $limited = $this->limit('email_test', self::TESTS_PER_TEN_MINUTES, 10 * 60)
            ?? $this->limit('email_test_day', self::TESTS_PER_DAY, 24 * 60 * 60);
        if ($limited !== null) {
            return $limited;
        }

        if (!$this->emails->sendTest($key, $to, $draft)) {
            return ErrorFactory::custom(
                'minpin_email_not_sent',
                __('The email server didn’t accept the message. Check your site’s mail settings.', 'minpin'),
                502,
            );
        }

        return new WP_REST_Response(['sent' => true, 'to' => $to], 200);
    }

    private function require(string $cap): bool|WP_Error
    {
        return $this->capChecker->can($cap) ? true : ErrorFactory::insufficientCapability($cap);
    }

    private function emailKey(WP_REST_Request $request, bool $isEmail = false): string|WP_Error
    {
        $key = $request->get_param('email');

        return is_string($key) && $this->emails->has($key, $isEmail)
            ? $key
            : ErrorFactory::custom('minpin_unknown_email', __('There is no such email.', 'minpin'), 404);
    }

    /** One bare address: no name, no list and nothing that could end a mail header. */
    private function address(mixed $raw): ?string
    {
        $address = is_string($raw) ? trim($raw, ' ') : '';

        return preg_match('/[\s\x00-\x1F\x7F,;<>]/', $address) === 0 && is_email($address) ? $address : null;
    }

    /** @return array<string, mixed>|WP_Error */
    private function draft(WP_REST_Request $request): array|WP_Error
    {
        $values = $request->get_param('values') ?? [];

        return is_array($values)
            ? $this->emails->draft($values)
            : ErrorFactory::custom(
                'minpin_invalid_settings',
                __('Send a JSON object.', 'minpin'),
                400,
                ['errors' => new \stdClass()],
            );
    }

    /** RateLimitHeaderFilter adds the Retry-After header. */
    private function limit(string $bucket, int $limit, int $seconds): ?WP_Error
    {
        $decision = $this->rateLimiter->check($bucket . ':' . get_current_user_id(), $limit, $seconds);

        return $decision->allowed ? null : ErrorFactory::rateLimited($bucket, $decision->retryAfter);
    }
}
