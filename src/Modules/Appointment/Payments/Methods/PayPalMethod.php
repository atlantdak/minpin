<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Payments\Methods;

use MinPin\Core\Contracts\PaymentGatewayDescriptor;
use MinPin\Core\Contracts\PaymentGatewayInterface;
use MinPin\Core\Payments\PayPal\PayPalAmount;
use MinPin\Core\Payments\PayPal\PayPalClient;
use MinPin\Core\Payments\PayPal\PayPalConfig;
use MinPin\Core\Payments\PayPal\PayPalGateway;
use MinPin\Core\Payments\PayPal\PayPalWebhookQuota;
use MinPin\Core\Security\ClientIpResolver;
use MinPin\Modules\Appointment\Rest\Settings\Fields\EncryptedKeyStorage;
use MinPin\Modules\Appointment\Rest\Settings\Fields\OptionFieldStorage;
use MinPin\Modules\Appointment\Rest\Settings\Fields\SettingField;
use MinPin\Modules\Appointment\Rest\Settings\Fields\SettingSection;
use MinPin\Plugin;
use MinPin\WordPress\Payments\PayPalOptions;
use MinPin\WordPress\Payments\PayPalTokenCache;

final class PayPalMethod implements PaymentMethod
{
    private const PATTERNS = [
        'paypal_client_id'  => PayPalConfig::CLIENT_ID_PATTERN,
        'paypal_webhook_id' => PayPalConfig::WEBHOOK_ID_PATTERN,
    ];

    /** Named as in the list PayPal shows. */
    private const EVENTS = [
        'Payment capture completed', 'Payment capture pending', 'Payment capture declined', 'Payment capture refunded',
        'Payment capture reversed', 'Payment refund pending', 'Payment refund failed',
    ];

    public function id(): string
    {
        return PayPalGateway::ID;
    }

    public function name(): string
    {
        return 'PayPal';
    }

    public function gateway(Plugin $plugin): PaymentGatewayInterface&PaymentGatewayDescriptor
    {
        return new PayPalGateway(
            PayPalOptions::config(...),
            static fn (PayPalConfig $config): PayPalClient => new PayPalClient($config, new PayPalTokenCache()),
            static fn (): bool => self::quota($plugin)->allows(),
            static fn () => self::quota($plugin)->verified(),
        );
    }

    public function section(\Closure $get, string $webhookUrl): SettingSection
    {
        $config = PayPalOptions::config($get);

        return new SettingSection('paypal', __('PayPal', 'minpin'), __('Customers pay from their PayPal account or with a card in PayPal’s window.', 'minpin'), [
            new SettingField(
                key: 'paypal_enabled',
                type: 'toggle',
                label: __('Take payments with PayPal', 'minpin'),
                storage: new OptionFieldStorage(PayPalOptions::PREFIX . 'enable'),
                default: false,
                help: __('Customers are asked to pay when “Confirm after payment” is chosen in the Booking settings.', 'minpin'),
                warning: $config->enabled && !$config->isComplete()
                    ? __('PayPal is on, but customers can’t pay yet: the client ID, the secret or the webhook ID is missing, or PayPal doesn’t support your currency.', 'minpin')
                    : null,
            ),
            new SettingField(
                key: 'paypal_test_mode',
                type: 'toggle',
                label: __('Test mode', 'minpin'),
                storage: new OptionFieldStorage(PayPalOptions::PREFIX . 'sandbox'),
                default: false,
                help: __('Use PayPal’s sandbox: no real money moves. Needs the client ID, secret and webhook of a sandbox app.', 'minpin'),
            ),
            new SettingField(
                key: 'paypal_title',
                type: 'text',
                label: __('Name in the booking form', 'minpin'),
                storage: new OptionFieldStorage(PayPalOptions::PREFIX . 'title'),
                default: '',
                maxLength: 60,
                placeholder: 'PayPal',
            ),
            new SettingField(
                key: 'paypal_client_id',
                type: 'text',
                label: __('Client ID', 'minpin'),
                storage: new OptionFieldStorage(PayPalOptions::PREFIX . 'client_id'),
                default: '',
                help: __('From your app in the PayPal developer dashboard, under “Apps & Credentials”.', 'minpin'),
            ),
            new SettingField(
                key: 'paypal_secret',
                type: 'text',
                label: __('Secret', 'minpin'),
                storage: new EncryptedKeyStorage(PayPalOptions::PREFIX . 'secret', secret: true),
                default: '',
                help: __('A saved secret is never shown again. Enter a new one to replace it.', 'minpin'),
            ),
            new SettingField(
                key: 'paypal_webhook_id',
                type: 'text',
                label: __('Webhook ID', 'minpin'),
                storage: new OptionFieldStorage(PayPalOptions::PREFIX . 'webhook_id'),
                default: '',
                help: __('In your PayPal app, add a webhook with the address and events above. Then copy its ID here. Without it PayPal can’t be switched on.', 'minpin'),
            ),
        ], ['url' => $webhookUrl, 'events' => self::EVENTS]);
    }

    public function problemWith(SettingField $field, #[\SensitiveParameter] string $value): ?string
    {
        return isset(self::PATTERNS[$field->key]) && preg_match(self::PATTERNS[$field->key], $value) !== 1
            ? __('This doesn’t look right. Copy it again from your PayPal app.', 'minpin')
            : null;
    }

    public function problems(array $values, \Closure $get): array
    {
        if ($values['paypal_enabled'] !== true) {
            return [];
        }

        $saved  = PayPalOptions::config($get);
        $secret = $values['paypal_secret'] === EncryptedKeyStorage::MASK ? $saved->secret : (string) $values['paypal_secret'];
        $errors = [];
        foreach (['paypal_client_id' => (string) $values['paypal_client_id'], 'paypal_secret' => $secret, 'paypal_webhook_id' => (string) $values['paypal_webhook_id']] as $key => $value) {
            if ($value === '') {
                $errors[$key] = __('Needed to take payments.', 'minpin');
            }
        }
        if (!PayPalAmount::supports($saved->currency)) {
            /* translators: %s: currency code, for example UAH. */
            $errors['paypal_enabled'] = sprintf(__('PayPal doesn’t take payments in %s.', 'minpin'), $saved->currency);
        }

        return $errors;
    }

    public function options(): array
    {
        return array_map(
            static fn (string $name): string => PayPalOptions::PREFIX . $name,
            ['enable', 'sandbox', 'title', 'client_id', 'secret', 'webhook_id'],
        );
    }

    public function transients(): array
    {
        return [PayPalTokenCache::TRANSIENT];
    }

    private static function quota(Plugin $plugin): PayPalWebhookQuota
    {
        $ip = $plugin->clientIpResolver()->resolve($_SERVER, $plugin->trustedProxies()->cidrs());

        return new PayPalWebhookQuota($plugin->rateLimiter(), ClientIpResolver::network($ip));
    }
}
