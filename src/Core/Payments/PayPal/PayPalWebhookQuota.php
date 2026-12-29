<?php

declare(strict_types=1);

namespace MinPin\Core\Payments\PayPal;

use MinPin\Core\Security\RateLimiter;

/**
 * How many events may be sent to PayPal for a check in a minute: the webhook address is public, and
 * every check is a request of ours. Only events PayPal did not sign stay counted, so forged ones never
 * use up the room of the real ones. PayPal repeats what was refused.
 */
final class PayPalWebhookQuota
{
    private const PER_ADDRESS = 20;
    private const IN_ALL      = 120;
    private const MINUTE      = 60;
    private const MONTH       = 30 * 86400;

    private readonly string $address;
    private readonly string $genuine;

    public function __construct(private readonly RateLimiter $limiter, string $network)
    {
        $this->address = 'paypal-webhook:ip:' . hash('sha256', $network);
        $this->genuine = 'paypal-webhook:genuine:' . hash('sha256', $network);
    }

    public function allows(): bool
    {
        if (!$this->limiter->check($this->address, self::PER_ADDRESS, self::MINUTE)->allowed) {
            return false;
        }

        // A sender of real events does not depend on what all the others send.
        return !$this->limiter->peek($this->genuine, 1)->allowed
            || $this->limiter->check('paypal-webhook', self::IN_ALL, self::MINUTE)->allowed;
    }

    /** The event allows() let through was signed by PayPal. */
    public function verified(): void
    {
        $this->limiter->giveBack($this->address);
        $this->limiter->check($this->genuine, 1, self::MONTH);
    }
}
