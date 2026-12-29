<?php

declare(strict_types=1);

namespace MinPin\Core\Payments\PayPal;

/** Keeps the access token between requests. An implementation never stores it in the clear. */
interface PayPalTokens
{
    /** The token saved for these credentials, null when there is none or it has expired. */
    public function get(PayPalConfig $config): ?string;

    public function put(PayPalConfig $config, #[\SensitiveParameter] string $token, int $seconds): void;

    public function forget(): void;
}
