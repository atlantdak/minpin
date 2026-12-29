<?php

declare(strict_types=1);

namespace MinPin\Core\Payments\Stripe;

final class StripeConfig
{
    public function __construct(
        public readonly bool $enabled = false,
        public readonly bool $testMode = false,
        public readonly string $title = '',
        public readonly string $publishableKey = '',
        #[\SensitiveParameter] public readonly string $secretKey = '',
        #[\SensitiveParameter] public readonly string $webhookSecret = '',
        public readonly string $paymentMethodConfiguration = '',
    ) {
    }

    /** The secret key is present and belongs to the chosen mode, so requests may be sent. */
    public function canCallStripe(): bool
    {
        return preg_match('/^(sk|rk)_' . $this->keyMode() . '_/', $this->secretKey) === 1;
    }

    /**
     * Everything a customer payment needs. Without the webhook secret no payment could ever
     * confirm a booking, so the gateway stays off.
     */
    public function isComplete(): bool
    {
        return $this->canCallStripe()
            && str_starts_with($this->publishableKey, 'pk_' . $this->keyMode() . '_')
            && str_starts_with($this->webhookSecret, 'whsec_');
    }

    private function keyMode(): string
    {
        return $this->testMode ? 'test' : 'live';
    }

    /** Never print the keys, whatever dumps this object. */
    public function __debugInfo(): array
    {
        return ['enabled' => $this->enabled, 'testMode' => $this->testMode, 'complete' => $this->isComplete()];
    }
}
