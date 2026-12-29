<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Settings\Handlers;

use MinPin\Core\Addons\AddonHook;
use MinPin\Core\Log;
use MinPin\Modules\Appointment\Payments\Methods\PaymentMethods;
use MinPin\Modules\Appointment\Rest\Settings\AbstractFieldGroupHandler;
use MinPin\Modules\Appointment\Rest\Settings\Fields\EncryptedKeyStorage;
use MinPin\Modules\Appointment\Rest\Settings\Fields\FieldOption;
use MinPin\Modules\Appointment\Rest\Settings\Fields\InvalidSetting;
use MinPin\Modules\Appointment\Rest\Settings\Fields\OptionFieldStorage;
use MinPin\Modules\Appointment\Rest\Settings\Fields\PaymentDeadlineField;
use MinPin\Modules\Appointment\Rest\Settings\Fields\SettingField;
use MinPin\Modules\Appointment\Rest\Settings\Fields\SettingSection;
use MinPin\Modules\Appointment\Rest\Settings\Fields\SettingsGroupDescriptor;

/**
 * "Payments" settings: a card for each of PaymentMethods, the default one, then the time to pay. Only for a site
 * administrator: whoever changes these keys decides which account receives the money.
 */
final class PaymentsSettingsHandler extends AbstractFieldGroupHandler
{
    public function groupId(): string
    {
        return 'payments';
    }

    public function readCap(?string $childId = null): ?string
    {
        return 'manage_options';
    }

    public function writeCap(?string $childId = null): string
    {
        return 'manage_options';
    }

    public function describe(): SettingsGroupDescriptor
    {
        $methods = $this->methodSections();

        return new SettingsGroupDescriptor(
            'payments',
            __('Payments', 'minpin'),
            __('How customers pay for bookings.', 'minpin'),
            false,
            [
                ...array_values($methods),
                new SettingSection(
                    'payment_default',
                    __('Default method', 'minpin'),
                    __('Chosen beforehand in the booking form. Customers can still pick another one.', 'minpin'),
                    [new SettingField(
                        key: 'default_payment_method',
                        type: 'select',
                        label: __('Default payment method', 'minpin'),
                        storage: new OptionFieldStorage('minpin_default_payment_method'),
                        default: '',
                        help: __('If this method is off, the first one that is on is used.', 'minpin'),
                        options: [
                            new FieldOption('', __('The first one that is on', 'minpin')),
                            ...array_map(static fn (string $id): FieldOption => new FieldOption($id, PaymentMethods::nameOf($id)), array_keys($methods)),
                        ],
                    )],
                ),
                new SettingSection(
                    'payment_deadline',
                    __('Waiting for payment', 'minpin'),
                    $this->options->get('minpin_confirmation_mode', 'auto') === 'payment'
                        ? __('Customers pay right after booking, and the payment confirms the booking.', 'minpin')
                        : __('Now customers aren’t asked to pay: that starts with “Confirm after payment” in the Booking settings.', 'minpin'),
                    [PaymentDeadlineField::create()],
                ),
            ],
            $this->env->isSecureSite()
                ? null
                : __('Your site doesn’t use https. Real payments need it: ask your hosting provider for an SSL certificate. Without https you can only try payments in test mode.', 'minpin'),
        );
    }

    /**
     * The cards of the payment methods. A faulty add-on loses its own card, not the whole screen,
     * and its keys can never be those of another method.
     *
     * @return array<string, SettingSection> by gateway id
     */
    private function methodSections(): array
    {
        $sections = [];
        $taken    = [];
        foreach (PaymentMethods::all() as $id => $method) {
            try {
                $section = $method->section($this->options->get(...), $this->env->webhookUrl($id));
            } catch (\Throwable $e) {
                AddonHook::report("the settings of the payment method {$id}", $e);
                continue;
            }
            $keys = array_column($section->fields, 'key');
            $own  = array_filter($keys, static fn (string $key): bool => str_starts_with($key, $id . '_'));
            if ($section->id !== $id || $own !== $keys || array_intersect($keys, $taken) !== []) {
                Log::error("MinPin: the settings of the payment method {$id} are not shown: the section id must be the gateway id, and every key must start with it and be new.");
                continue;
            }
            $sections[$id] = $section;
            $taken         = [...$taken, ...$keys];
        }

        return $sections;
    }

    protected function validateField(SettingField $field, mixed $raw): mixed
    {
        $value = parent::validateField($field, $raw);
        if (!is_string($value) || $value === '' || ($value === EncryptedKeyStorage::MASK && $field->storage instanceof EncryptedKeyStorage)) {
            return $value;
        }
        foreach ($this->methodSections() as $id => $section) {
            // Only the method the field belongs to sees the value: it may be a secret.
            if (in_array($field->key, array_column($section->fields, 'key'), true)) {
                $problem = PaymentMethods::all()[$id]->problemWith($field, $value);

                return $problem === null ? $value : new InvalidSetting($problem);
            }
        }

        return $value;
    }

    /** A payment method can be on only with everything it needs. */
    protected function crossValidate(array $merged): array
    {
        $errors = [];
        foreach ($this->methodSections() as $id => $section) {
            $own    = array_intersect_key($merged, array_flip(array_column($section->fields, 'key')));
            $errors = PaymentMethods::all()[$id]->problems($own, $this->options->get(...)) + $errors;
        }

        return $errors;
    }

    protected function isStored(SettingField $field, mixed $sent, mixed $read): bool
    {
        return $field->storage instanceof EncryptedKeyStorage
            ? $field->storage->holds($this->options, (string) $sent)
            : parent::isStored($field, $sent, $read);
    }
}
