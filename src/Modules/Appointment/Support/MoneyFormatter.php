<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Support;

use MinPin\Modules\Appointment\SettingsAdapter;

/**
 * Server-side money formatter — the PHP twin of core/format/money.ts. Used where
 * a response must carry a display-ready price string (e.g. the Overview dashboard
 * widgets, which expect pre-formatted values). Mirrors the same symbol/position/
 * separator/decimal rules so server and client output match.
 */
final class MoneyFormatter
{
    public function __construct(private readonly SettingsAdapter $settings)
    {
    }

    public function format(string|float|int $amount): string
    {
        return self::formatWith(
            (float) $amount,
            $this->settings->getCurrencySymbol(),
            $this->settings->getCurrencyPosition(),
            $this->settings->getDecimalsCount(),
            $this->settings->getDecimalSeparator(),
            $this->settings->getThousandSeparator(),
        );
    }

    public static function formatWith(
        float $value,
        string $symbol,
        string $position,
        int $decimals,
        string $decimalSeparator,
        string $thousandSeparator,
    ): string {
        $digits = max(0, $decimals);
        $number = \number_format(abs($value), $digits, $decimalSeparator, $thousandSeparator);
        $body   = $symbol !== '' ? self::applyPosition($symbol, $number, $position) : $number;

        return ($value < 0 ? '-' : '') . $body;
    }

    private static function applyPosition(string $symbol, string $number, string $position): string
    {
        return match ($position) {
            'after'             => $number . $symbol,
            'before_with_space' => $symbol . ' ' . $number,
            'after_with_space'  => $number . ' ' . $symbol,
            default             => $symbol . $number,
        };
    }
}
