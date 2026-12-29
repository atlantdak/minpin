<?php

declare(strict_types=1);

namespace MinPin\WordPress\Format;

/** Dates and times the way Settings → General of WordPress says. */
final class DateTimeFormatter
{
    public static function dateFormat(): string
    {
        return (string) get_option('date_format', 'F j, Y');
    }

    public static function timeFormat(): string
    {
        return (string) get_option('time_format', 'H:i');
    }

    /** @param string $format 'public' (site format, translated), 'internal' (Y-m-d) or a PHP format */
    public static function date(\DateTimeInterface $date, string $format = 'public'): string
    {
        if ($format === 'public') {
            // date_i18n() takes the timestamp as local time: midnight UTC keeps the calendar date.
            $day = new \DateTimeImmutable($date->format('Y-m-d 00:00:00'), new \DateTimeZone('UTC'));

            return (string) date_i18n(self::dateFormat(), $day->getTimestamp());
        }

        return $date->format($format === 'internal' ? 'Y-m-d' : $format);
    }

    /** @param string $format 'public' (site format, am/pm in the language of WordPress), 'internal' (H:i) or a PHP format */
    public static function time(\DateTimeInterface $time, string $format = 'public'): string
    {
        return $time->format(match ($format) {
            'public'   => self::withMeridiem(self::timeFormat(), (int) $time->format('G')),
            'internal' => 'H:i',
            default    => $format,
        });
    }

    /** The format with "am" or "pm" as the words of the language WordPress has them in. */
    private static function withMeridiem(string $format, int $hour): string
    {
        $locale = $GLOBALS['wp_locale'] ?? null;
        if (!is_object($locale) || !method_exists($locale, 'get_meridiem')) {
            return $format;
        }

        return (string) preg_replace_callback('/\\\\.|[aA]/s', static function (array $match) use ($locale, $hour): string {
            if (strlen($match[0]) > 1) {
                return $match[0];
            }
            $word = (string) $locale->get_meridiem($match[0] === 'a' ? ($hour < 12 ? 'am' : 'pm') : ($hour < 12 ? 'AM' : 'PM'));

            return (string) preg_replace('/./su', '\\\\$0', $word);
        }, $format);
    }

    /**
     * @param int    $minutes minutes since midnight; a day or more starts over
     * @param string $format  see time()
     */
    public static function minutes(int $minutes, string $format = 'public'): string
    {
        $minutes %= 1440;
        $today = new \DateTimeImmutable('today', wp_timezone());

        return self::time($today->setTime(intdiv($minutes, 60), $minutes % 60), $format);
    }

    /** "30m", "1h", "1d 1h 30m". */
    public static function duration(int $minutes): string
    {
        $days  = intdiv($minutes, 1440);
        $hours = intdiv($minutes % 1440, 60);
        $rest  = $minutes % 60;
        $parts = [];

        if ($days !== 0) {
            // Translators: %d: The amount of days.
            $parts[] = sprintf(esc_html_x('%dd', 'Duration (days)', 'minpin'), $days);
        }
        if ($hours !== 0) {
            // Translators: %d: The amount of hours.
            $parts[] = sprintf(esc_html_x('%dh', 'Duration (hours)', 'minpin'), $hours);
        }
        if ($rest !== 0 || $parts === []) {
            // Translators: %d: The amount of minutes.
            $parts[] = sprintf(esc_html_x('%dm', 'Duration (minutes)', 'minpin'), $rest);
        }

        return implode(' ', $parts);
    }
}
