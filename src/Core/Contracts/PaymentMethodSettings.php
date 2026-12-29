<?php

declare(strict_types=1);

namespace MinPin\Core\Contracts;

use MinPin\Modules\Appointment\Rest\Settings\Fields\SettingField;
use MinPin\Modules\Appointment\Rest\Settings\Fields\SettingSection;

/**
 * How a payment method is called and set up; registered together with its gateway
 * (GatewayRegistry::register(), docs/addons/payment-gateways.md).
 */
interface PaymentMethodSettings
{
    /** The name in the admin app and in exports, whatever the site owner calls it in the booking form. */
    public function name(): string;

    /**
     * Its card on the "Payments" screen. The section id is the gateway id and every key starts with "{id}_";
     * {id}_enabled and {id}_test_mode give the card its state. Secrets are stored by EncryptedKeyStorage(secret: true).
     *
     * @param \Closure(string, mixed): mixed $get reads an option
     */
    public function section(\Closure $get, string $webhookUrl): SettingSection;

    /** What is wrong with a value typed into one of its fields; null when nothing. */
    public function problemWith(SettingField $field, #[\SensitiveParameter] string $value): ?string;

    /**
     * What keeps the method from being switched on.
     *
     * @param array<string, mixed>           $values its settings as they would be after saving; a saved secret is EncryptedKeyStorage::MASK
     * @param \Closure(string, mixed): mixed $get    reads an option
     * @return array<string, string> field key => message
     */
    public function problems(array $values, \Closure $get): array;
}
