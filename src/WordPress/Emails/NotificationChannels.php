<?php

declare(strict_types=1);

namespace MinPin\WordPress\Emails;

use MinPin\Core\Addons\AddonHook;
use MinPin\Core\Log;

/**
 * What a notification can be sent with. Email is built in; an add-on brings one more channel (SMS, a
 * messenger, push). MinPin decides what, to whom and when, and writes the history; a channel only
 * delivers, and only where the person may be written to: consent and opting out are its business.
 */
final class NotificationChannels
{
    public const EMAIL = 'email';

    /**
     * Filter: array<string, array{label: string, audiences?: list<string>, send: callable(Email, string): ?bool}>.
     * `send` gets the notification with its booking and visits, and its text without HTML. It answers
     * whether the message was taken; null: this person must not or cannot be written to.
     */
    public const FILTER = 'minpin_notification_channels';

    /** An add-on has no field for other addresses. */
    private const AUDIENCES = ['customer', 'employee', 'admin'];

    /** @return array<string, array{label: string, audiences: list<string>, send: callable}> of add-ons */
    public static function ofAddons(): array
    {
        $out = [];
        foreach (AddonHook::read(self::FILTER) ?? [] as $id => $channel) {
            if (
                $id === self::EMAIL || !AddonHook::isName($id) || !is_array($channel)
                || !is_string($channel['label'] ?? null) || !is_callable($channel['send'] ?? null)
            ) {
                Log::error('MinPin: ' . self::FILTER . ' has a wrong channel: ' . $id);
                continue;
            }
            $out[$id] = [
                'label'     => $channel['label'],
                'audiences' => array_values(array_intersect(self::AUDIENCES, (array) ($channel['audiences'] ?? self::AUDIENCES))),
                'send'      => $channel['send'],
            ];
        }

        return $out;
    }

    /** @return array<string, array{label: string, audiences: list<string>}> */
    public static function all(): array
    {
        return [
            self::EMAIL => ['label' => __('Email', 'minpin'), 'audiences' => CustomNotification::AUDIENCES],
            ...array_map(static fn (array $channel): array => ['label' => $channel['label'], 'audiences' => $channel['audiences']], self::ofAddons()),
        ];
    }
}
