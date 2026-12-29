<?php

declare(strict_types=1);

namespace MinPin\Core\DateTime;

/** Calendar dates in the site timezone. */
final class SiteClock
{
    /**
     * @param ?string   $timezone null → wp_timezone_string(); tests pass an explicit zone
     * @param ?\Closure $now      null → the current instant; tests pass a fixed one
     */
    public function __construct(
        private readonly ?string $timezone = null,
        private readonly ?\Closure $now = null,
    ) {
    }

    /** Whether $value is a real calendar date written as Y-m-d. */
    public static function isDate(string $value): bool
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $parsed !== false && $parsed->format('Y-m-d') === $value;
    }

    /** Today's date at the site, Y-m-d. */
    public function today(): string
    {
        return $this->dateOf($this->now !== null ? ($this->now)() : new \DateTimeImmutable('now'));
    }

    /** The site-local date of an instant, Y-m-d. */
    public function dateOf(\DateTimeImmutable $instant): string
    {
        $name = $this->timezone ?? (function_exists('wp_timezone_string') ? wp_timezone_string() : 'UTC');

        return $instant->setTimezone(new \DateTimeZone($name !== '' ? $name : 'UTC'))->format('Y-m-d');
    }
}
