<?php

declare(strict_types=1);

namespace MinPin\WordPress\BotCheck;

use MinPin\Core\Contracts\BotCheck;
use MinPin\WordPress\Rest\ErrorFactory;
use WP_Error;

/** The check of the booking form: Turnstile, or the one an add-on puts in its place. */
class BotChecks
{
    public const FILTER = 'minpin_bot_check';

    public function current(): ?BotCheck
    {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- The constant starts with minpin_.
        $check = apply_filters(self::FILTER, Turnstile::fromOptions());

        return $check instanceof BotCheck ? $check : null;
    }

    /** @return array{id: string, script_url: string, data: object}|null what the form needs; null when nothing is checked */
    public function forForm(): ?array
    {
        $check = $this->current();

        return $check === null ? null : [
            'id' => $check->id(), 'script_url' => $check->scriptUrl(), 'data' => (object) $check->formData(),
        ];
    }

    public function refusal(mixed $token, string $ip, string $attempt): ?WP_Error
    {
        $check = $this->current();
        if ($check === null || $check->passes(is_string($token) ? trim($token) : '', $ip, $attempt)) {
            return null;
        }

        // The check goes along: a form from a page cache may not know about it yet.
        return ErrorFactory::custom(
            'minpin_bot_check_failed',
            __('We could not check that you are a person. Please try again.', 'minpin'),
            403,
            ['bot_check' => $this->forForm()],
        );
    }
}
