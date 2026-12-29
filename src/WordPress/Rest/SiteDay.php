<?php

declare(strict_types=1);

namespace MinPin\WordPress\Rest;

/** A day of the site in a list filter ("2030-01-31") as a moment in UTC. */
final class SiteDay
{
    public const PATTERN = '^\\d{4}-\\d{2}-\\d{2}$';

    /** When the day starts, $plus days later; null for anything that is not a day. */
    public static function startGmt(mixed $day, int $plus = 0, ?\DateTimeZone $zone = null): ?string
    {
        if (!is_string($day) || preg_match('/' . self::PATTERN . '/', $day) !== 1) {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $day, $zone ?? new \DateTimeZone(wp_timezone_string()));

        return $date === false ? null
            : $date->modify("+{$plus} days")->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
