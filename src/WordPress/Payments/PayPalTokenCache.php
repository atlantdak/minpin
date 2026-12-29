<?php

declare(strict_types=1);

namespace MinPin\WordPress\Payments;

use MinPin\Core\Payments\PayPal\PayPalConfig;
use MinPin\Core\Payments\PayPal\PayPalTokens;
use MinPin\Core\Security\StoredSecret;

/** The access token in a transient, encrypted like the keys; without encryption it is not kept. */
final class PayPalTokenCache implements PayPalTokens
{
    public const TRANSIENT = 'minpin_paypal_access_token';

    public function get(PayPalConfig $config): ?string
    {
        $stored = get_transient(self::TRANSIENT);
        $saved  = is_string($stored) ? json_decode(StoredSecret::decrypt($stored), true) : null;
        if (!is_array($saved) || ($saved['for'] ?? null) !== self::owner($config) || (int) ($saved['until'] ?? 0) <= time()) {
            return null;
        }

        return is_string($saved['token'] ?? null) && $saved['token'] !== '' ? $saved['token'] : null;
    }

    public function put(PayPalConfig $config, #[\SensitiveParameter] string $token, int $seconds): void
    {
        $plain     = (string) json_encode(['for' => self::owner($config), 'until' => time() + $seconds, 'token' => $token]);
        $encrypted = StoredSecret::encrypt($plain);
        if ($encrypted !== $plain) {
            set_transient(self::TRANSIENT, $encrypted, $seconds);
        }
    }

    public function forget(): void
    {
        delete_transient(self::TRANSIENT);
    }

    /** A token of other keys or of the other mode is never used. */
    private static function owner(PayPalConfig $config): string
    {
        return hash('sha256', $config->apiHost() . '|' . $config->clientId . '|' . $config->secret);
    }
}
