<?php

declare(strict_types=1);

namespace MinPin\WordPress\Payments;

use MinPin\Core\Payments\Stripe\StripeConfig;
use MinPin\Core\Security\StoredSecret;

/** The Stripe options; the three keys are stored encrypted. */
final class StripeOptions
{
    public const PREFIX = 'minpin_stripe_payment_gateway_';

    /** @param (\Closure(string, mixed): mixed)|null $get where the options are read, get_option() by default */
    public static function config(?\Closure $get = null): StripeConfig
    {
        $get ??= get_option(...);

        return new StripeConfig(
            enabled: (bool) $get(self::PREFIX . 'enable', false),
            testMode: (bool) $get(self::PREFIX . 'sandbox', false),
            title: (string) $get(self::PREFIX . 'title', ''),
            publishableKey: self::decrypt($get(self::PREFIX . 'public_key', '')),
            secretKey: self::decrypt($get(self::PREFIX . 'secret_key', '')),
            webhookSecret: self::decrypt($get(self::PREFIX . 'webhook_key', '')),
            paymentMethodConfiguration: (string) $get(self::PREFIX . 'payment_method_configuration', ''),
        );
    }

    public static function encrypt(#[\SensitiveParameter] string $key): string
    {
        return StoredSecret::encrypt($key);
    }

    public static function decrypt(mixed $stored): string
    {
        return is_string($stored) && $stored !== '' ? trim(StoredSecret::decrypt($stored)) : '';
    }
}
