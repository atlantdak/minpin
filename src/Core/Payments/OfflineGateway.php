<?php

declare(strict_types=1);

namespace MinPin\Core\Payments;

use MinPin\Core\Contracts\GivesFormData;
use MinPin\Core\Contracts\PaymentGatewayDescriptor;
use MinPin\Core\Contracts\PaymentGatewayInterface;
use MinPin\Core\ValueObjects\Money;

/**
 * Paying on site or by bank transfer. The payment stays pending until staff records the money, and
 * the booking goes on hold: it keeps its time and waits for staff.
 */
final class OfflineGateway implements PaymentGatewayInterface, PaymentGatewayDescriptor, GivesFormData
{
    /** @param \Closure(string): string $setting enable, title, description, instructions */
    public function __construct(
        private readonly string $id,
        private readonly \Closure $name,
        private readonly \Closure $setting,
    ) {
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getName(): string
    {
        return ($this->setting)('title') ?: ($this->name)();
    }

    public function isActive(): bool
    {
        return (bool) ($this->setting)('enable');
    }

    public function instructions(): string
    {
        return ($this->setting)('instructions');
    }

    public function formData(): array
    {
        return ['offline' => true, 'description' => ($this->setting)('description')];
    }

    public function createIntent(Payment $payment, array $options = []): IntentResult
    {
        return new IntentResult((int) $payment->getId(), '', ['instructions' => $this->instructions()]);
    }

    public function handleWebhook(string $rawBody, string $signatureHeader): ?PaymentEvent
    {
        throw new \RuntimeException('An offline payment method has no webhook.');
    }

    public function supportsRefunds(): bool
    {
        return false;
    }

    public function refund(Payment $payment, Money $amount, ?string $reason = null, ?int $refundId = null): RefundResult
    {
        throw new \LogicException('Money of an offline payment is given back by hand.');
    }

    public function getSettingsFields(): array
    {
        return [];
    }
}
