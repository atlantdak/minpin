<?php

declare(strict_types=1);

namespace MinPin\WordPress\Admin;

/**
 * Normalizes the WordPress site timezone into a single, always-valid contract for
 * the admin SPA.
 *
 * `wp_timezone_string()` returns an IANA name (e.g. "America/New_York") when the
 * site is configured by city, but a bare UTC offset ("+00:00", "+05:30") when it
 * is configured by manual offset. The bare "+00:00" is exactly the confusing value
 * users were seeing. We map zero offset to the clean IANA "UTC" and leave other
 * offsets as-is — both PHP `DateTimeZone` and modern `Intl.DateTimeFormat` accept
 * offset zones, and mapping them to Etc/GMT zones risks sign-inversion/half-hour
 * bugs.
 */
final class SiteTimezone
{
    /**
     * Normalize a raw timezone string to a valid identifier.
     *
     * Empty / zero-offset → "UTC"; named zones and non-zero offsets pass through.
     */
    public static function normalize(string $raw): string
    {
        if ($raw === '' || $raw === '+00:00' || $raw === '-00:00') {
            return 'UTC';
        }

        return $raw;
    }

    /**
     * The normalized site timezone identifier, read from WordPress.
     */
    public static function name(): string
    {
        $raw = \function_exists('wp_timezone_string') ? (string) \wp_timezone_string() : 'UTC';

        return self::normalize($raw);
    }
}
