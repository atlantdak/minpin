<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\GoogleCalendar;

use MinPin\Core\Security\StoredSecret;

/** The keys of the owner's app in Google Cloud. Add-ons use the same app: docs/addons/extension-points.md. */
final class GoogleClient
{
    public const ID_OPTION     = 'minpin_google_client_id';
    public const SECRET_OPTION = 'minpin_google_client_secret';

    /** An add-on whose own keys are entered lends them: array{client: string, secret: string}|null. */
    public const FILTER = 'minpin_google_client';

    /**
     * Whether something uses the access of a Google account to the app: bool, client ID, Google's id
     * of the person or ''. Asked before the access is revoked, when the one who asks has let it go.
     */
    public const IN_USE_FILTER = 'minpin_google_account_in_use';

    /** @return array{client: string, secret: string}|null null until both are entered in the settings of MinPin */
    public static function own(): ?array
    {
        $keys = [
            'client' => StoredSecret::decrypt((string) get_option(self::ID_OPTION, '')),
            'secret' => StoredSecret::decrypt((string) get_option(self::SECRET_OPTION, '')),
        ];

        return in_array('', $keys, true) ? null : $keys;
    }

    /** @return array{client: string, secret: string}|null */
    public static function keys(): ?array
    {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- The constant starts with minpin_.
        $keys = self::own() ?? apply_filters(self::FILTER, null);

        return is_string($keys['client'] ?? null) && is_string($keys['secret'] ?? null) && $keys['client'] !== '' && $keys['secret'] !== ''
            ? ['client' => $keys['client'], 'secret' => $keys['secret']]
            : null;
    }
}
