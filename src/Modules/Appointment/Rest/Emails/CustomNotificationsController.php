<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Emails;

use MinPin\Modules\Appointment\Rest\Settings\AbstractFieldGroupHandler;
use MinPin\WordPress\Emails\CustomNotification;
use MinPin\WordPress\Emails\CustomNotifications;
use MinPin\WordPress\Emails\NotificationChannels;
use MinPin\WordPress\Emails\PlainText;
use MinPin\WordPress\Rest\CapChecker;
use MinPin\WordPress\Rest\ErrorFactory;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * The owner's own notifications. They are listed by GET /emails/catalog together with those of
 * MinPin, and their texts and switches are settings of the "emails" group like all others.
 *
 *   POST   /minpin/v1/emails/custom       — name, event, audience, channel, services, employees
 *   PUT    /minpin/v1/emails/custom/{id}  — name, event, services, employees: the texts depend on the others
 *   DELETE /minpin/v1/emails/custom/{id}  — with its texts
 */
final class CustomNotificationsController extends WP_REST_Controller
{
    private const NAME_LENGTH = 100;

    private const MAX_IDS = 200;

    public function __construct(private readonly CustomNotifications $notifications, private readonly CapChecker $capChecker)
    {
        $this->namespace = 'minpin/v1';
        $this->rest_base = 'emails/custom';
    }

    public function register_routes(): void
    {
        register_rest_route($this->namespace, '/' . $this->rest_base, [[
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'create_item'],
            'permission_callback' => [$this, 'permission_callback'],
        ]]);
        register_rest_route($this->namespace, '/' . $this->rest_base . '/(?P<id>\d+)', [
            [
                'methods'             => WP_REST_Server::EDITABLE,
                'callback'            => [$this, 'update_item'],
                'permission_callback' => [$this, 'permission_callback'],
            ],
            [
                'methods'             => WP_REST_Server::DELETABLE,
                'callback'            => [$this, 'delete_item'],
                'permission_callback' => [$this, 'permission_callback'],
            ],
        ]);
    }

    public function permission_callback(): bool|WP_Error
    {
        return $this->capChecker->can(AbstractFieldGroupHandler::CAP) ? true : ErrorFactory::insufficientCapability(AbstractFieldGroupHandler::CAP);
    }

    /** @param WP_REST_Request $request */
    public function create_item($request): WP_REST_Response|WP_Error
    {
        if (count($this->notifications->all()) >= CustomNotifications::MAX) {
            return ErrorFactory::custom(
                'minpin_too_many_notifications',
                /* translators: %d: a number. */
                sprintf(__('There can be no more than %d notifications of your own.', 'minpin'), CustomNotifications::MAX),
                409,
            );
        }
        $channel = NotificationChannels::all()[(string) $this->text($request, 'channel', NotificationChannels::EMAIL)] ?? null;
        if ($channel === null || !in_array($request->get_param('audience'), $channel['audiences'], true)) {
            return self::invalid('audience', __('Choose who gets it.', 'minpin'));
        }
        $new = $this->read($request, [
            'id'       => 0,
            'audience' => $request->get_param('audience'),
            'channel'  => $this->text($request, 'channel', NotificationChannels::EMAIL),
        ]);

        return $new instanceof WP_Error ? $new : new WP_REST_Response(self::shape($this->notifications->add($new)), 201);
    }

    /** @param WP_REST_Request $request */
    public function update_item($request): WP_REST_Response|WP_Error
    {
        $present = $this->notifications->get(self::id($request));
        if ($present === null) {
            return self::notFound();
        }
        $changed = $this->read($request, $present->toArray());
        if ($changed instanceof WP_Error) {
            return $changed;
        }
        $this->notifications->replace($changed);

        return new WP_REST_Response(self::shape($changed), 200);
    }

    /** @param WP_REST_Request $request */
    public function delete_item($request): WP_REST_Response|WP_Error
    {
        $id = self::id($request);
        if ($this->notifications->get($id) === null) {
            return self::notFound();
        }
        $this->notifications->remove($id);

        return new WP_REST_Response(['deleted' => true, 'id' => $id], 200);
    }

    /** @param array<string, mixed> $present what a request leaves out stays */
    private function read(WP_REST_Request $request, array $present): CustomNotification|WP_Error
    {
        $name = PlainText::sanitizeLine((string) $this->text($request, 'name', (string) ($present['name'] ?? '')));
        if ($name === '' || mb_strlen($name) > self::NAME_LENGTH) {
            /* translators: %d: number of characters. */
            return self::invalid('name', sprintf(__('Enter a name of up to %d characters.', 'minpin'), self::NAME_LENGTH));
        }
        $event = $this->text($request, 'event', (string) ($present['event'] ?? ''));
        if (!in_array($event, CustomNotification::EVENTS, true)) {
            return self::invalid('event', __('Choose when to send it.', 'minpin'));
        }
        $lists = [];
        foreach (['services', 'employees'] as $field) {
            $ids = $request->get_param($field) ?? $present[$field] ?? [];
            if (!is_array($ids) || count($ids) > self::MAX_IDS || array_filter($ids, static fn (mixed $id): bool => !is_int($id) || $id < 1) !== []) {
                return self::invalid($field, __('Choose from the list.', 'minpin'));
            }
            $lists[$field] = array_values(array_unique($ids));
        }

        return CustomNotification::fromArray(['name' => $name, 'event' => $event] + $lists + $present);
    }

    /** @return string|null null: something else than text */
    private function text(WP_REST_Request $request, string $field, string $default): ?string
    {
        $value = $request->get_param($field) ?? $default;

        return is_string($value) ? $value : null;
    }

    /** From the address: get_param() would take the one of the body. */
    private static function id(WP_REST_Request $request): int
    {
        return (int) ($request->get_url_params()['id'] ?? 0);
    }

    /** @return array<string, mixed> */
    private static function shape(CustomNotification $one): array
    {
        return ['key' => $one->key()] + $one->toArray();
    }

    private static function invalid(string $field, string $message): WP_Error
    {
        return ErrorFactory::custom('minpin_invalid_notification', $message, 400, ['errors' => [$field => $message]]);
    }

    private static function notFound(): WP_Error
    {
        return ErrorFactory::custom('minpin_notification_not_found', __('There is no such notification.', 'minpin'), 404);
    }
}
