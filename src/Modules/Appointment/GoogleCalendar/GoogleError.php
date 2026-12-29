<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\GoogleCalendar;

use MinPin\WordPress\Brand\Brand;

/** Why Google did not do what was asked. Only a reason of ours: its own words may have email addresses in them. */
final class GoogleError extends \RuntimeException
{
    /** Wrong for everything in the account, not for one event. */
    private const OF_ACCOUNT = ['no_keys', 'keys', 'off', 'lost', 'revoked', 'scopes', 'api_off', 'gone'];

    /** Only connecting again helps. */
    public const FINAL = ['off', 'lost', 'revoked', 'scopes'];

    /**
     * @param bool     $temporary  worth trying again later
     * @param int|null $retryAfter seconds Google asked to wait
     */
    public function __construct(
        public readonly string $reason,
        public readonly bool $temporary = false,
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct("Google Calendar: {$reason}");
    }

    public function isOfAccount(): bool
    {
        return in_array($this->reason, self::OF_ACCOUNT, true);
    }

    public static function describe(string $reason): string
    {
        return match ($reason) {
            'no_keys'       => __('Google Calendar is not set up yet: a site administrator enters the keys in Settings → Google Calendar.', 'minpin'),
            'keys'          => __('Google does not accept the client ID or the client secret. A site administrator checks them in Settings → Google Calendar.', 'minpin'),
            'off'           => __('The calendar was connected with other keys. Connect it again.', 'minpin'),
            'lost'          => __('The saved access cannot be read any more: the secret keys of the site have changed. Connect the calendar again.', 'minpin'),
            'revoked'       => __('Google has ended the access. Connect the calendar again.', 'minpin'),
            'scopes'        => sprintf(/* translators: %s: name of the product. */ __('%s was not given the right to keep a calendar of its own. Connect again and leave the right ticked on Google’s page.', 'minpin'), Brand::name()),
            'busy_scope'    => sprintf(/* translators: %s: name of the product. */ __('The calendar is connected, but %s was not given the right to see when you are busy. To close that time for booking, turn it on again and leave the right ticked on Google’s page.', 'minpin'), Brand::name()),
            'gone'          => sprintf(/* translators: %s: name of the product. */ __('The %s calendar was deleted in Google. A new one is being made.', 'minpin'), Brand::name()),
            'api_off'       => __('The Google Calendar API is off in the Google Cloud project. Turn it on and wait a few minutes.', 'minpin'),
            'forbidden'     => __('Google did not allow it.', 'minpin'),
            'limit'         => __('Google asks to wait: too many requests.', 'minpin'),
            'unavailable'   => __('Google does not answer.', 'minpin'),
            'denied'        => __('The calendar was not connected: the access was not allowed on Google’s page.', 'minpin'),
            'state'         => __('The calendar was not connected: the request was too old or did not start here. Try again.', 'minpin'),
            'https'         => __('Google sends people back only to an address with https. Set up https on the site first.', 'minpin'),
            'no_encryption' => __('The access cannot be stored safely: the server lacks the PHP extension OpenSSL.', 'minpin'),
            /* translators: %s: a number, the code of the error. */
            default         => sprintf(__('Google refused. The code of the error: %s.', 'minpin'), preg_replace('/\D/', '', $reason)),
        };
    }
}
