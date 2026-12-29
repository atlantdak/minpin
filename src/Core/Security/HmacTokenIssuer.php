<?php

declare(strict_types=1);

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Our own tables, or the database server itself: WordPress has no functions for them.

namespace MinPin\Core\Security;

use Closure;

class HmacTokenIssuer
{
    /** @var Closure():int */
    private Closure $now;

    public function __construct(
        private readonly string $secret,
        ?Closure $nowProvider = null,
    ) {
        $this->now = $nowProvider ?? static fn(): int => time();
    }

    /**
     * @param array<string, mixed> $claims Will be merged with {issued_at, expires_at}.
     */
    public function issue(array $claims, int $ttlSeconds): string
    {
        $now = ($this->now)();
        $claims['issued_at'] = $now;
        $claims['expires_at'] = $now + $ttlSeconds;

        $payload = $this->base64UrlEncode(json_encode($claims, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $sig = $this->base64UrlEncode(hash_hmac('sha256', $payload, $this->secret, true));

        return $payload . '.' . $sig;
    }

    public function verify(string $token): HmacVerifyResult
    {
        $claims = $this->decodeAndVerify($token);
        if ($claims === null) {
            return new HmacVerifyResult(HmacVerifyResult::INVALID);
        }

        if (($this->now)() > (int) ($claims['expires_at'] ?? 0)) {
            return new HmacVerifyResult(HmacVerifyResult::EXPIRED, $claims);
        }

        if ($this->isUsed($token)) {
            return new HmacVerifyResult(HmacVerifyResult::USED, $claims);
        }

        return new HmacVerifyResult(HmacVerifyResult::VALID, $claims);
    }

    public function consume(string $token): void
    {
        $decoded = $this->decodeAndVerify($token);
        if ($decoded === null) {
            return; // fail-closed — do not write on tampered/malformed tokens
        }

        /** @var \wpdb $wpdb */
        global $wpdb;
        $hash = hash('sha256', $token);
        $now = ($this->now)();
        $wpdb->insert(
            $wpdb->prefix . 'minpin_used_tokens',
            [
                'token_hash' => $hash,
                'booking_uid' => (string) ($decoded['booking_uid'] ?? ''),
                'used_at' => $now,
                'expires_at' => (int) ($decoded['expires_at'] ?? $now + 3600) + 86400,
            ],
            ['%s', '%s', '%d', '%d']
        );
    }

    /**
     * Atomically consume a token using INSERT IGNORE to prevent TOCTOU races.
     *
     * Returns true  — token was fresh; caller may proceed.
     * Returns false — token was already consumed; caller must reject (treat as USED).
     *
     * If the token is malformed or tampered, returns false (fail-closed).
     */
    public function consumeAtomic(string $token): bool
    {
        $decoded = $this->decodeAndVerify($token);
        if ($decoded === null) {
            return false; // fail-closed — refuse malformed/tampered tokens
        }

        /** @var \wpdb $wpdb */
        global $wpdb;
        $hash = hash('sha256', $token);
        $now = ($this->now)();

        // INSERT IGNORE: if the row already exists, rows_affected = 0
        $wpdb->query(
            $wpdb->prepare(
                "INSERT IGNORE INTO `{$wpdb->prefix}minpin_used_tokens`
                 (`token_hash`, `booking_uid`, `used_at`, `expires_at`)
                 VALUES (%s, %s, %d, %d)",
                $hash,
                (string) ($decoded['booking_uid'] ?? ''),
                $now,
                (int) ($decoded['expires_at'] ?? $now + 3600) + 86400,
            )
        );

        return $wpdb->rows_affected > 0;
    }

    /**
     * Decode the expires_at claim from an already-issued token string.
     * Returns the integer timestamp embedded in the token, or 0 on failure.
     *
     * Note: this method DOES verify the signature via decodeAndVerify() to
     * guard against tampered tokens. It does not check expiry or used-status —
     * those checks are the responsibility of verify().
     */
    public function decodeIssuedExpiry(string $token): int
    {
        $claims = $this->decodeAndVerify($token);
        return (int) ($claims['expires_at'] ?? 0);
    }

    private function isUsed(string $token): bool
    {
        /** @var \wpdb $wpdb */
        global $wpdb;
        $hash = hash('sha256', $token);
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT token_hash FROM {$wpdb->prefix}minpin_used_tokens WHERE token_hash = %s",
                $hash
            ),
            \ARRAY_A
        );
        return $row !== null;
    }

    /**
     * Verify signature and decode claims. Returns claims array or null on any failure.
     * Used by both verify() (to then check expiry/used) and consume() (to refuse junk).
     *
     * @return array<string, mixed>|null
     */
    private function decodeAndVerify(string $token): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2) {
            return null;
        }
        [$payload, $sig] = $parts;
        if ($payload === '' || $sig === '') {
            return null;
        }

        $expected = $this->base64UrlEncode(hash_hmac('sha256', $payload, $this->secret, true));
        if (!hash_equals($expected, $sig)) {
            return null;
        }

        $json = $this->base64UrlDecode($payload);
        if ($json === null) {
            return null;
        }
        try {
            $claims = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }
        if (!is_array($claims)) {
            return null;
        }
        return $claims;
    }

    private function base64UrlEncode(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $s): ?string
    {
        $padded = strtr($s, '-_', '+/');
        $pad = strlen($padded) % 4;
        if ($pad !== 0) {
            $padded .= str_repeat('=', 4 - $pad);
        }
        $decoded = base64_decode($padded, true);
        return $decoded === false ? null : $decoded;
    }
}
