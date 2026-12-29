<?php

declare(strict_types=1);

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Messages for the log and for JSON answers, not HTML.

namespace MinPin\Core\Payments\Stripe;

use MinPin\Core\Payments\GatewayRejectedException;
use MinPin\Core\ValueObjects\Money;

/**
 * Stripe takes integers in the smallest unit of the currency.
 *
 * @see https://docs.stripe.com/currencies#zero-decimal and #special-cases (checked 2026-12-25)
 */
final class StripeAmount
{
    private const ZERO_DECIMAL = [
        'BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'VND', 'VUV', 'XAF', 'XOF', 'XPF',
    ];

    /** No fraction, but Stripe still expects two zeros at the end. */
    private const ZERO_DECIMAL_SENT_AS_TWO = ['ISK', 'UGX'];

    private const THREE_DECIMAL = ['BHD', 'JOD', 'KWD', 'OMR', 'TND'];

    /** @throws GatewayRejectedException when the currency cannot express the fraction */
    public static function toMinor(Money $money): int
    {
        $currency   = $money->getCurrency();
        $noFraction = in_array($currency, self::ZERO_DECIMAL, true)
            || in_array($currency, self::ZERO_DECIMAL_SENT_AS_TWO, true);

        if ($noFraction && bccomp($money->getAmount(), bcadd($money->getAmount(), '0', 0), 2) !== 0) {
            throw new GatewayRejectedException(sprintf('%s amounts cannot have a fraction.', $currency));
        }

        return (int) bcmul($money->getAmount(), self::factor($currency), 0);
    }

    public static function fromMinor(int $minor, string $currency): Money
    {
        $currency = strtoupper($currency);

        return Money::from(bcdiv((string) $minor, self::factor($currency), 3), $currency);
    }

    /** @return numeric-string */
    private static function factor(string $currency): string
    {
        return match (true) {
            in_array($currency, self::ZERO_DECIMAL, true)  => '1',
            in_array($currency, self::THREE_DECIMAL, true) => '1000',
            default                                        => '100',
        };
    }
}
