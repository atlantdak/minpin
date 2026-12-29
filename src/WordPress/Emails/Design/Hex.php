<?php

declare(strict_types=1);

namespace MinPin\WordPress\Emails\Design;

/**
 * "#rrggbb" color arithmetic.
 */
final class Hex
{
    /** "#abc" and "#AABBCC" as "#aabbcc", null for anything else. */
    public static function normalize(mixed $value): ?string
    {
        if (!is_string($value) || preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/Di', $value, $m) !== 1) {
            return null;
        }
        $hex = strtolower($m[1]);

        return '#' . (strlen($hex) === 3 ? $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2] : $hex);
    }

    /** @return array{int, int, int} */
    public static function rgb(string $hex): array
    {
        $n = (int) hexdec(substr($hex, 1));

        return [($n >> 16) & 255, ($n >> 8) & 255, $n & 255];
    }

    /** $from with $share (0–1) of $to in it. */
    public static function mix(string $from, string $to, float $share): string
    {
        $a = self::rgb($from);
        $b = self::rgb($to);
        $c = static fn (int $i): int => (int) round($a[$i] + ($b[$i] - $a[$i]) * $share);

        return sprintf('#%02x%02x%02x', $c(0), $c(1), $c(2));
    }

    /** WCAG relative luminance, 0–1. */
    public static function luminance(string $hex): float
    {
        [$r, $g, $b] = array_map(static function (int $channel): float {
            $c = $channel / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, self::rgb($hex));

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }
}
