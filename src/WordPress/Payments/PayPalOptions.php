<?php

declare(strict_types=1);

namespace MinPin\WordPress\Payments;

use MinPin\Core\Payments\PayPal\PayPalConfig;

/** The PayPal options; the secret is stored encrypted. */
final class PayPalOptions
{
    public const PREFIX = 'minpin_paypal_payment_gateway_';

    /** @param (\Closure(string, mixed): mixed)|null $get where the options are read, get_option() by default */
    public static function config(?\Closure $get = null): PayPalConfig
    {
        $get ??= get_option(...);

        return new PayPalConfig(
            enabled: (bool) $get(self::PREFIX . 'enable', false),
            testMode: (bool) $get(self::PREFIX . 'sandbox', false),
            title: (string) $get(self::PREFIX . 'title', ''),
            clientId: trim((string) $get(self::PREFIX . 'client_id', '')),
            secret: StripeOptions::decrypt($get(self::PREFIX . 'secret', '')),
            webhookId: trim((string) $get(self::PREFIX . 'webhook_id', '')),
            currency: (string) $get('minpin_currency', 'EUR'),
        );
    }
}
