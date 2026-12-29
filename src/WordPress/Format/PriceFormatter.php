<?php

declare(strict_types=1);

namespace MinPin\WordPress\Format;

use MinPin\Modules\Appointment\SettingsAdapter;
use MinPin\WordPress\Reference\Currencies;

/**
 * Prices on the site and in emails: "€1,500", "5.50 zł". A fraction of zeros is cut, unlike in
 * MoneyFormatter, which serves the admin.
 *
 * Optional arguments of both formats, by default from the settings: currency_symbol (HTML-encoded),
 * currency_position, decimal_separator, thousand_separator, decimals, trim_zeros (true).
 *
 * Zero is a number like any other.
 */
final class PriceFormatter
{
    /** @param array<string, mixed> $args */
    public static function text(float $price, array $args = []): string
    {
        $args = self::args($args);
        $text = self::number($price, $args);

        if (!empty($args['currency_symbol'])) {
            $text = html_entity_decode(self::place($text, $args['currency_symbol'], ' ', $args['currency_position']));
        }

        return ($price < 0 ? '-' : '') . $text;
    }

    /** @param array<string, mixed> $args */
    public static function html(float $price, array $args = []): string
    {
        $args = self::args($args);
        $html = self::number($price, $args);

        if (!empty($args['currency_symbol'])) {
            $symbol = '<span class="minpin-currency">' . $args['currency_symbol'] . '</span>';
            $html   = self::place($html, $symbol, '&nbsp;', $args['currency_position']);
        }

        return '<span class="minpin-price">' . ($price < 0 ? '-' : '') . $html . '</span>';
    }

    /**
     * Arguments for a price in this currency: a booking keeps its own when the site changes to another.
     *
     * @return array<string, mixed>
     */
    public static function inCurrency(?string $code): array
    {
        return ($code ?? '') === '' ? [] : ['currency_symbol' => Currencies::shared()->symbol($code) ?: esc_html($code)];
    }

    /** "5.00" → "5", "5.50" stays. */
    public static function trimZeros(string $number, ?string $decimalSeparator = null): string
    {
        $separator = $decimalSeparator ?? (new SettingsAdapter())->getDecimalSeparator();

        return (string) preg_replace('/' . preg_quote($separator, '/') . '0++$/', '', $number);
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private static function args(array $args): array
    {
        $settings = new SettingsAdapter();

        return array_merge([
            'currency_symbol'    => Currencies::shared()->symbol($settings->getCurrency()),
            'currency_position'  => $settings->getCurrencyPosition(),
            'decimal_separator'  => $settings->getDecimalSeparator(),
            'thousand_separator' => $settings->getThousandSeparator(),
            'decimals'           => $settings->getDecimalsCount(),
            'trim_zeros'         => true,
        ], $args);
    }

    /** @param array<string, mixed> $args */
    private static function number(float $price, array $args): string
    {
        $number = number_format(abs($price), $args['decimals'], $args['decimal_separator'], $args['thousand_separator']);

        // By the separator of the settings, whatever $args say: prices have always been printed so.
        return $args['trim_zeros'] ? self::trimZeros($number) : $number;
    }

    private static function place(string $number, string $symbol, string $space, string $position): string
    {
        return match ($position) {
            'before'            => $symbol . $number,
            'after'             => $number . $symbol,
            'before_with_space' => $symbol . $space . $number,
            'after_with_space'  => $number . $space . $symbol,
            default             => $number,
        };
    }
}
