<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Import;

/** How the other plugins write things down, in the form MinPin keeps them. */
final class SourceValues
{
    public static function money(mixed $amount): string
    {
        return number_format(max(0.0, (float) $amount), 2, '.', '');
    }

    /** The part of an amount shared by several bookings that belongs to one of them. */
    public static function share(float $amount, float $part, float $whole, int $count): float
    {
        return $whole > 0 ? $amount * $part / $whole : $amount / max(1, $count);
    }

    /** "2026-05-04 10:00:00" of the time zone in UTC; null for an empty or a wrong date. */
    public static function utc(mixed $local, \DateTimeZone $zone): ?string
    {
        $local = (string) $local;
        if ($local === '' || str_starts_with($local, '0000')) {
            return null;
        }
        try {
            return (new \DateTimeImmutable($local, $zone))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        } catch (\Exception) {
            return null;
        }
    }

    /** A time of day; an end after midnight is the end of this day. */
    public static function time(mixed $time): string
    {
        [$hours, $minutes] = array_map('intval', [...explode(':', (string) $time), 0]);

        return $hours >= 24 ? '24:00:00' : sprintf('%02d:%02d:00', $hours, $minutes);
    }

    public static function timeOfMinutes(int $minutes): string
    {
        return self::time(intdiv($minutes, 60) . ':' . $minutes % 60);
    }

    /** #rrggbb, or nothing. */
    public static function color(mixed $color): string
    {
        $color = strtolower(trim((string) $color));
        if (preg_match('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/D', $color, $short) === 1) {
            return "#{$short[1]}{$short[1]}{$short[2]}{$short[2]}{$short[3]}{$short[3]}";
        }

        return preg_match('/^#[0-9a-f]{6}$/D', $color) === 1 ? $color : '';
    }

    /**
     * Days off that are still ahead. One of every year is written for this year and the next.
     *
     * @return list<array{0: string, 1: string}> first and last day
     */
    public static function daysOff(string $from, string $to, bool $isYearly, \DateTimeImmutable $today): array
    {
        $first = \DateTimeImmutable::createFromFormat('!Y-m-d', substr($from, 0, 10));
        $last  = \DateTimeImmutable::createFromFormat('!Y-m-d', substr($to, 0, 10));
        if ($first === false || $last === false || $last < $first) {
            return [];
        }
        $spans = [];
        foreach ($isYearly ? [-1, 0, 1] : [null] as $shift) {
            $years = $shift === null ? 0 : (int) $today->format('Y') + $shift - (int) $first->format('Y');
            $spans[] = [$first->modify("{$years} years")->format('Y-m-d'), $last->modify("{$years} years")->format('Y-m-d')];
        }

        return array_values(array_filter($spans, static fn (array $span): bool => $span[1] >= $today->format('Y-m-d')));
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    public static function byId(array $rows): array
    {
        return array_column($rows, null, 'id');
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return array<int, list<array<string, mixed>>>
     */
    public static function groups(array $rows, string $column): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $groups[(int) $row[$column]][] = $row;
        }

        return $groups;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<int>
     */
    public static function ids(array $rows, string $column): array
    {
        return array_map('intval', array_column($rows, $column));
    }
}
