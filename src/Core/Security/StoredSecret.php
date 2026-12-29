<?php

declare(strict_types=1);

namespace MinPin\Core\Security;

/**
 * Keys of payment services and add-ons as they are stored in options.
 *
 * "v1:" . base64(IV . tag . AES-256-GCM(value)), the key is made of wp_salt(). A value that was
 * changed in the database, or was encrypted with another salt, does not pass the tag and reads as ''.
 * One without the prefix was never encrypted and comes back as it is.
 */
final class StoredSecret
{
    private const CIPHER = 'aes-256-gcm';
    private const PREFIX = 'v1:';
    private const IV     = 12;
    private const TAG    = 16;

    public static function encrypt(#[\SensitiveParameter] ?string $value): string
    {
        $value = (string) $value;
        if ($value === '' || !self::isAvailable()) {
            return $value;
        }

        $iv     = random_bytes(self::IV);
        $tag    = '';
        $cipher = openssl_encrypt($value, self::CIPHER, self::key(), OPENSSL_RAW_DATA, $iv, $tag, '', self::TAG);

        return $cipher === false
            ? throw new \RuntimeException('The key could not be encrypted.')
            : self::PREFIX . base64_encode($iv . $tag . $cipher);
    }

    public static function decrypt(?string $stored): string
    {
        $stored = (string) $stored;

        return str_starts_with($stored, self::PREFIX) ? self::read($stored) : $stored;
    }

    /** Without OpenSSL or the salts of WordPress a secret is stored as plain text; the settings say so. */
    public static function isAvailable(): bool
    {
        return self::salt() !== '' && self::knows(self::CIPHER);
    }

    private static function read(string $stored): string
    {
        $raw = base64_decode(substr($stored, strlen(self::PREFIX)), true);
        if ($raw === false || strlen($raw) <= self::IV + self::TAG || !self::isAvailable()) {
            return '';
        }

        return (string) openssl_decrypt(
            substr($raw, self::IV + self::TAG),
            self::CIPHER,
            self::key(),
            OPENSSL_RAW_DATA,
            substr($raw, 0, self::IV),
            substr($raw, self::IV, self::TAG),
        );
    }

    private static function knows(string $cipher): bool
    {
        return function_exists('openssl_encrypt') && in_array($cipher, openssl_get_cipher_methods(), true);
    }

    private static function key(): string
    {
        return hash_hmac('sha256', self::CIPHER, self::salt(), true);
    }

    private static function salt(): string
    {
        return function_exists('wp_salt') ? (string) wp_salt() : '';
    }
}
