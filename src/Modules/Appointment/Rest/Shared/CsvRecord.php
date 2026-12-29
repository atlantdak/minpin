<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Shared;

/** One line of an exported CSV file. */
final class CsvRecord
{
    /** Excel reads a CSV as UTF-8 only when it starts with this mark. */
    public const BOM = "\xEF\xBB\xBF";

    /** @param array<int, mixed> $cells */
    public static function of(array $cells): string
    {
        // phpcs:ignore WordPress.WP.AlternativeFunctions -- In memory, not a file.
        $stream = fopen('php://memory', 'r+');
        if ($stream === false || fputcsv($stream, array_map(self::cell(...), $cells), ',', '"', '', "\r\n") === false) {
            throw new \RuntimeException('A CSV record could not be written.');
        }
        rewind($stream);
        $record = (string) stream_get_contents($stream);
        // phpcs:ignore WordPress.WP.AlternativeFunctions -- In memory, not a file.
        fclose($stream);

        return $record;
    }

    /** A site timezone by name; an unknown one reads as UTC. */
    public static function timezone(string $name): \DateTimeZone
    {
        try {
            return new \DateTimeZone($name);
        } catch (\Throwable) {
            return new \DateTimeZone('UTC');
        }
    }

    /** "2030-01-02 00:30" on the site's clock; empty for no time. */
    public static function localTime(?string $gmt, \DateTimeZone $zone): string
    {
        if ($gmt === null || $gmt === '') {
            return '';
        }

        return (new \DateTimeImmutable($gmt, new \DateTimeZone('UTC')))->setTimezone($zone)->format('Y-m-d H:i');
    }

    /**
     * A cell a spreadsheet would run as a formula gets a leading apostrophe: Excel and Google
     * Sheets start a formula at =, +, - or @ (the full-width forms too), also after spaces, tabs
     * and line breaks. Customers type their own names, so every value goes through here.
     */
    private static function cell(mixed $value): string
    {
        $text = mb_scrub((string) $value, 'UTF-8');

        return preg_match('/^(?:[\t\r\n]|[\s\p{Z}\p{C}]*[=+\-@\x{FF1D}\x{FF0B}\x{FF0D}\x{FF20}])/u', $text) === 1
            ? "'" . $text
            : $text;
    }
}
