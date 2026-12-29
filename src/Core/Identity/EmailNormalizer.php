<?php

declare(strict_types=1);

namespace MinPin\Core\Identity;

class EmailNormalizer
{
    public function normalize(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }

        // Basic split on the last '@'
        $atPos = strrpos($trimmed, '@');
        if ($atPos === false || $atPos === 0 || $atPos === strlen($trimmed) - 1) {
            return null;
        }

        $localRaw = substr($trimmed, 0, $atPos);
        $domainRaw = substr($trimmed, $atPos + 1);
        if ($localRaw === '' || $domainRaw === '') {
            return null;
        }

        // Lowercase localpart (pragmatic; strict RFC 5321 says case-sensitive localpart,
        // but every real mail server we care about is case-insensitive).
        $local = strtolower($localRaw);

        // Punycode IDN domain. Returns false on failure; we bail with null.
        if (function_exists('idn_to_ascii')) {
            $domain = idn_to_ascii($domainRaw, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
            if ($domain === false) {
                return null;
            }
        } else {
            $domain = strtolower($domainRaw);
        }
        $domain = strtolower($domain);

        $candidate = $local . '@' . $domain;
        if (filter_var($candidate, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }

        return $candidate;
    }
}
