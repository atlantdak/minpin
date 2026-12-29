<?php

declare(strict_types=1);

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Messages for the log and for JSON answers, not HTML.

namespace MinPin\Core\Payments\PayPal;

use MinPin\Core\Payments\GatewayRejectedException;
use MinPin\Core\ValueObjects\Money;

/**
 * PayPal takes decimal strings in the currencies of its own list.
 *
 * @see https://developer.paypal.com/api/rest/reference/currency-codes/ (checked 2026-12-25)
 */
final class PayPalAmount
{
    private const CURRENCIES = [
        'AUD', 'BRL', 'CAD', 'CNY', 'CZK', 'DKK', 'EUR', 'HKD', 'HUF', 'ILS', 'JPY', 'MYR', 'MXN', 'TWD', 'NZD',
        'NOK', 'PHP', 'PLN', 'GBP', 'RUB', 'SGD', 'SEK', 'CHF', 'THB', 'USD',
    ];

    /** PayPal refuses a decimal amount in these. */
    private const NO_FRACTION = ['HUF', 'JPY', 'TWD'];

    public static function supports(string $currency): bool
    {
        return in_array($currency, self::CURRENCIES, true);
    }

    /**
     * @return array{currency_code: string, value: string}
     * @throws GatewayRejectedException when PayPal cannot take this sum; it is never rounded
     */
    public static function toApi(Money $money): array
    {
        $currency = $money->getCurrency();
        if (!self::supports($currency)) {
            throw new GatewayRejectedException(sprintf('PayPal does not take payments in %s.', $currency));
        }
        $scale = in_array($currency, self::NO_FRACTION, true) ? 0 : 2;
        $value = bcadd($money->getAmount(), '0', $scale);
        if (bccomp($value, $money->getAmount(), 2) !== 0) {
            throw new GatewayRejectedException(sprintf('%s amounts cannot have a fraction at PayPal.', $currency));
        }

        return ['currency_code' => $currency, 'value' => $value];
    }

    /** @param mixed $amount an amount object of the API */
    public static function fromApi(mixed $amount): Money
    {
        $value    = is_array($amount) ? ($amount['value'] ?? null) : null;
        $currency = is_array($amount) ? ($amount['currency_code'] ?? null) : null;
        if (
            !is_string($value) || preg_match('/^\d{1,12}(\.\d{1,2})?$/', $value) !== 1
            || !is_string($currency) || !self::supports($currency)
        ) {
            throw new \RuntimeException('PayPal answered with an unreadable amount.');
        }

        return Money::from($value, $currency);
    }
}
