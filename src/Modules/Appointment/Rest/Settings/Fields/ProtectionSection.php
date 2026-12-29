<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Settings\Fields;

use MinPin\WordPress\BotCheck\Turnstile;

/** Limits and the bot check of the booking form. */
final class ProtectionSection
{
    public static function create(): SettingSection
    {
        return new SettingSection(
            'protection',
            __('Protection from fake bookings', 'minpin'),
            __('Keeps your calendar free when somebody fills it on purpose. Bookings you add here in the admin are never limited.', 'minpin'),
            [
                new SettingField(
                    key: 'open_visits_per_customer',
                    type: 'number',
                    label: __('Upcoming visits per customer', 'minpin'),
                    storage: new OptionFieldStorage('minpin_open_visits_per_customer'),
                    default: 10,
                    help: __('How many unpaid or not yet confirmed visits one email or phone may have. Enter 0 for no limit.', 'minpin'),
                    min: 0,
                    max: 1000,
                ),
                new SettingField(
                    key: 'open_visits_per_address',
                    type: 'number',
                    label: __('Upcoming visits from one internet connection', 'minpin'),
                    storage: new OptionFieldStorage('minpin_open_visits_per_address'),
                    default: 30,
                    help: __('A family or an office shares one connection. Raise it or enter 0 if customers book on a shared tablet.', 'minpin'),
                    min: 0,
                    max: 10000,
                ),
                new SettingField(
                    key: 'turnstile_site_key',
                    type: 'text',
                    label: __('Turnstile site key', 'minpin'),
                    storage: new OptionFieldStorage(Turnstile::SITE_KEY),
                    default: '',
                    help: __('Cloudflare Turnstile is a free check that a person books, not a program. It is on while both keys are filled in. Visitors’ browsers then load it from Cloudflare: mention this in your privacy policy.', 'minpin'),
                    maxLength: 200,
                    requiresSiteAdmin: true,
                ),
                new SettingField(
                    key: 'turnstile_secret_key',
                    type: 'text',
                    label: __('Turnstile secret key', 'minpin'),
                    storage: new EncryptedKeyStorage(Turnstile::SECRET, secret: true),
                    default: '',
                    maxLength: 200,
                    warning: self::problem(),
                    requiresSiteAdmin: true,
                ),
            ],
        );
    }

    private static function problem(): ?string
    {
        return match (get_transient(Turnstile::PROBLEM)) {
            'secret'      => __('Cloudflare does not accept this key, so bookings are taken without the check. Copy the key again.', 'minpin'),
            'unavailable' => __('Cloudflare did not answer lately, so some bookings were taken without the check.', 'minpin'),
            default       => null,
        };
    }
}
