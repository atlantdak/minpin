<?php

declare(strict_types=1);

namespace MinPin\Core\Payments\PayPal;

final class PayPalConfig
{
    public const CLIENT_ID_PATTERN  = '/^[A-Za-z0-9_-]{20,128}$/';
    public const WEBHOOK_ID_PATTERN = '/^[A-Za-z0-9]{10,50}$/';

    public function __construct(
        public readonly bool $enabled = false,
        public readonly bool $testMode = false,
        public readonly string $title = '',
        public readonly string $clientId = '',
        #[\SensitiveParameter] public readonly string $secret = '',
        public readonly string $webhookId = '',
        /** The site currency; a booking may still have another one. */
        public readonly string $currency = 'EUR',
    ) {
    }

    /** Requests may be sent. */
    public function canCallPayPal(): bool
    {
        return preg_match(self::CLIENT_ID_PATTERN, $this->clientId) === 1 && $this->secret !== '';
    }

    public function canVerifyWebhooks(): bool
    {
        return $this->canCallPayPal() && preg_match(self::WEBHOOK_ID_PATTERN, $this->webhookId) === 1;
    }

    /**
     * Everything a customer payment needs. Without the webhook id a payment under review and a
     * refund made at PayPal would never reach us, so the gateway stays off.
     */
    public function isComplete(): bool
    {
        return $this->canVerifyWebhooks() && PayPalAmount::supports($this->currency);
    }

    public function apiHost(): string
    {
        return $this->testMode ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com';
    }

    /** Never print the keys, whatever dumps this object. */
    public function __debugInfo(): array
    {
        return ['enabled' => $this->enabled, 'testMode' => $this->testMode, 'complete' => $this->isComplete()];
    }
}
