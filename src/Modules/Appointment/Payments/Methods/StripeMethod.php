<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Payments\Methods;

use MinPin\Core\Contracts\PaymentGatewayDescriptor;
use MinPin\Core\Contracts\PaymentGatewayInterface;
use MinPin\Core\Payments\Stripe\StripeGateway;
use MinPin\Modules\Appointment\Rest\Settings\Fields\EncryptedKeyStorage;
use MinPin\Modules\Appointment\Rest\Settings\Fields\OptionFieldStorage;
use MinPin\Modules\Appointment\Rest\Settings\Fields\SettingField;
use MinPin\Modules\Appointment\Rest\Settings\Fields\SettingSection;
use MinPin\Plugin;
use MinPin\WordPress\Payments\StripeOptions;

final class StripeMethod implements PaymentMethod
{
    /** What each key must look like; %s is the mode. */
    private const KEY_PATTERNS = [
        'stripe_publishable_key' => '/^pk_(?:%s)_\w+$/',
        'stripe_secret_key'      => '/^(?:sk|rk)_(?:%s)_\w+$/',
        'stripe_webhook_secret'  => '/^whsec_\S+$/',
    ];

    private const EVENTS = [
        'payment_intent.succeeded', 'payment_intent.processing', 'payment_intent.payment_failed', 'payment_intent.canceled',
        'refund.created', 'refund.updated', 'refund.failed',
    ];

    public function id(): string
    {
        return StripeGateway::ID;
    }

    public function name(): string
    {
        return 'Stripe';
    }

    public function gateway(Plugin $plugin): PaymentGatewayInterface&PaymentGatewayDescriptor
    {
        return new StripeGateway(StripeOptions::config(...));
    }

    public function section(\Closure $get, string $webhookUrl): SettingSection
    {
        $config = StripeOptions::config($get);

        return new SettingSection('stripe', __('Stripe', 'minpin'), __('Cards, Apple Pay, Google Pay and the other methods switched on in your Stripe account.', 'minpin'), [
            new SettingField(
                key: 'stripe_enabled',
                type: 'toggle',
                label: __('Take payments with Stripe', 'minpin'),
                storage: new OptionFieldStorage(StripeOptions::PREFIX . 'enable'),
                default: false,
                help: __('Customers are asked to pay when “Confirm after payment” is chosen in the Booking settings.', 'minpin'),
                warning: $config->enabled && !$config->isComplete()
                    ? __('Stripe is on, but customers can’t pay yet: a key is missing or belongs to the other mode.', 'minpin')
                    : null,
            ),
            new SettingField(
                key: 'stripe_test_mode',
                type: 'toggle',
                label: __('Test mode', 'minpin'),
                storage: new OptionFieldStorage(StripeOptions::PREFIX . 'sandbox'),
                default: false,
                help: __('Pay with Stripe’s test cards: no real money moves. Needs the test keys and a webhook made in test mode.', 'minpin'),
                warning: $config->enabled && $config->testMode
                    ? __('Test mode is on: customers can’t pay with a real card, and you receive no money.', 'minpin')
                    : null,
            ),
            new SettingField(
                key: 'stripe_title',
                type: 'text',
                label: __('Name in the booking form', 'minpin'),
                storage: new OptionFieldStorage(StripeOptions::PREFIX . 'title'),
                default: '',
                maxLength: 60,
                placeholder: 'Stripe',
            ),
            new SettingField(
                key: 'stripe_publishable_key',
                type: 'text',
                label: __('Publishable key', 'minpin'),
                storage: new EncryptedKeyStorage(StripeOptions::PREFIX . 'public_key', secret: false),
                default: '',
                warning: self::modeProblem('stripe_publishable_key', $config->publishableKey, $config->testMode),
                placeholder: 'pk_…',
            ),
            new SettingField(
                key: 'stripe_secret_key',
                type: 'text',
                label: __('Secret key', 'minpin'),
                storage: new EncryptedKeyStorage(StripeOptions::PREFIX . 'secret_key', secret: true),
                default: '',
                help: __('A saved key is never shown again. Enter a new one to replace it.', 'minpin'),
                warning: self::modeProblem('stripe_secret_key', $config->secretKey, $config->testMode),
                placeholder: 'sk_…',
            ),
            new SettingField(
                key: 'stripe_webhook_secret',
                type: 'text',
                label: __('Webhook signing secret', 'minpin'),
                storage: new EncryptedKeyStorage(StripeOptions::PREFIX . 'webhook_key', secret: true),
                default: '',
                help: __('In Stripe, add a webhook endpoint with the address and events above and the API version 2024-10-28 or later. Then copy its signing secret here. Without it no payment can confirm a booking.', 'minpin'),
                placeholder: 'whsec_…',
            ),
        ], ['url' => $webhookUrl, 'events' => self::EVENTS]);
    }

    public function problemWith(SettingField $field, #[\SensitiveParameter] string $value): ?string
    {
        if (!isset(self::KEY_PATTERNS[$field->key]) || self::fits($field->key, $value, 'test|live')) {
            return null;
        }

        return sprintf(
            /* translators: %s: beginning of a key, for example "sk_…". */
            __('This doesn’t look like the right key. It starts with %s', 'minpin'),
            (string) $field->placeholder,
        );
    }

    /** The keys must be there and of the chosen mode. */
    public function problems(array $values, \Closure $get): array
    {
        if ($values['stripe_enabled'] !== true) {
            return [];
        }

        $saved  = StripeOptions::config($get);
        $errors = [];
        foreach (['stripe_publishable_key' => '', 'stripe_secret_key' => $saved->secretKey, 'stripe_webhook_secret' => $saved->webhookSecret] as $key => $stored) {
            $value = $values[$key] === EncryptedKeyStorage::MASK ? $stored : (string) $values[$key];
            if ($value === '') {
                $errors[$key] = __('Needed to take payments.', 'minpin');
            } elseif (($problem = self::modeProblem($key, $value, $values['stripe_test_mode'] === true)) !== null) {
                $errors[$key] = $problem;
            }
        }

        return $errors;
    }

    /** payment_method_configuration has no field: it is read from sites that set it before. */
    public function options(): array
    {
        return array_map(
            static fn (string $name): string => StripeOptions::PREFIX . $name,
            ['enable', 'sandbox', 'title', 'public_key', 'secret_key', 'webhook_key', 'payment_method_configuration'],
        );
    }

    public function transients(): array
    {
        return [];
    }

    /** What to say about a key that is not of the chosen mode; null when it is, or there is no key. */
    private static function modeProblem(string $key, #[\SensitiveParameter] string $value, bool $testMode): ?string
    {
        if ($value === '' || self::fits($key, $value, $testMode ? 'test' : 'live')) {
            return null;
        }

        return $testMode
            ? __('This key is for real payments. Test mode needs a test key.', 'minpin')
            : __('This is a test key. Turn on test mode, or enter the live key.', 'minpin');
    }

    private static function fits(string $key, #[\SensitiveParameter] string $value, string $mode): bool
    {
        return preg_match(sprintf(self::KEY_PATTERNS[$key], $mode), $value) === 1;
    }
}
