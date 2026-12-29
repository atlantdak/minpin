<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Payments\Methods;

use MinPin\Core\Contracts\PaymentGatewayDescriptor;
use MinPin\Core\Contracts\PaymentGatewayInterface;
use MinPin\Core\Payments\OfflineGateway;
use MinPin\Core\Payments\OfflinePayments;
use MinPin\Modules\Appointment\Rest\Settings\Fields\OptionFieldStorage;
use MinPin\Modules\Appointment\Rest\Settings\Fields\SettingField;
use MinPin\Modules\Appointment\Rest\Settings\Fields\SettingSection;
use MinPin\Plugin;

/** "Pay on site" and "Bank transfer". */
final class OfflineMethod implements PaymentMethod
{
    private function __construct(private readonly string $id)
    {
    }

    public static function onSite(): self
    {
        return new self(OfflinePayments::ON_SITE);
    }

    public static function transfer(): self
    {
        return new self(OfflinePayments::TRANSFER);
    }

    public function id(): string
    {
        return $this->id;
    }

    public function name(): string
    {
        return $this->isTransfer() ? __('Bank transfer', 'minpin') : __('Pay on site', 'minpin');
    }

    public function gateway(Plugin $plugin): PaymentGatewayInterface&PaymentGatewayDescriptor
    {
        return new OfflineGateway(
            $this->id,
            $this->name(...),
            fn (string $name): string => trim((string) get_option($this->option($name), '')),
        );
    }

    public function section(\Closure $get, string $webhookUrl): SettingSection
    {
        $transfer = $this->isTransfer();

        return new SettingSection(
            $this->id,
            $this->name(),
            $transfer
                ? __('Customers get your bank details and send the money themselves.', 'minpin')
                : __('Customers pay when they come: in cash or by card.', 'minpin'),
            [
                new SettingField(
                    key: $this->id . '_enabled',
                    type: 'toggle',
                    label: $transfer ? __('Offer bank transfer', 'minpin') : __('Let customers pay on site', 'minpin'),
                    storage: new OptionFieldStorage($this->option('enable')),
                    default: false,
                    help: __('Offered when “Confirm after payment” is chosen in the Booking settings. Such a booking goes on hold: it keeps its time and waits until you confirm it or record the payment. It is never cancelled by itself.', 'minpin'),
                ),
                $this->text('title', 'text', __('Name in the booking form', 'minpin'), 60, placeholder: $this->name()),
                $this->text('description', 'textarea', __('Description', 'minpin'), 500, __('Shown next to the choice, before the customer decides.', 'minpin')),
                $this->text(
                    'instructions',
                    'textarea',
                    __('Instructions for the customer', 'minpin'),
                    2000,
                    $transfer
                        ? __('Shown after booking and sent in the “Booking received” email. Write your account number and what to put in the payment reference.', 'minpin')
                        : __('Shown after booking and sent in the “Booking received” email. For example, how one can pay at your place.', 'minpin'),
                ),
            ],
        );
    }

    private function text(string $name, string $type, string $label, int $max, ?string $help = null, ?string $placeholder = null): SettingField
    {
        return new SettingField(
            key: "{$this->id}_{$name}",
            type: $type,
            label: $label,
            storage: new OptionFieldStorage($this->option($name)),
            default: '',
            help: $help,
            maxLength: $max,
            placeholder: $placeholder,
            plainText: true,
        );
    }

    public function problemWith(SettingField $field, #[\SensitiveParameter] string $value): ?string
    {
        return null;
    }

    /** Without the bank details nobody can send the money. */
    public function problems(array $values, \Closure $get): array
    {
        return $this->isTransfer() && $values[$this->id . '_enabled'] === true && trim((string) $values[$this->id . '_instructions']) === ''
            ? [$this->id . '_instructions' => __('Write where to send the money.', 'minpin')]
            : [];
    }

    public function options(): array
    {
        return array_map($this->option(...), ['enable', 'title', 'description', 'instructions']);
    }

    public function transients(): array
    {
        return [];
    }

    private function option(string $name): string
    {
        return "minpin_{$this->id}_payment_gateway_{$name}";
    }

    private function isTransfer(): bool
    {
        return $this->id === OfflinePayments::TRANSFER;
    }
}
