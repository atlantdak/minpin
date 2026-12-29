<?php

declare(strict_types=1);

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Messages for the log and for JSON answers, not HTML.

namespace MinPin\Core\Coupons;

/**
 * Turns raw coupon values into what the minpin_coupons columns hold. A value that has no safe
 * meaning throws: a broken expiry date must not become "never expires".
 */
final class CouponValues
{
    public const CODE_MAX_LENGTH = 100;

    public const TYPES = ['fixed', 'percentage'];

    /** @throws \InvalidArgumentException */
    public static function code(string $value): string
    {
        $code = trim($value);
        if (mb_strlen($code) > self::CODE_MAX_LENGTH) {
            throw new \InvalidArgumentException(sprintf('Coupon code is longer than %d characters.', self::CODE_MAX_LENGTH));
        }

        return $code;
    }

    /** @throws \InvalidArgumentException */
    public static function type(string $value): string
    {
        if (!in_array($value, self::TYPES, true)) {
            throw new \InvalidArgumentException('Coupon discount type must be "fixed" or "percentage".');
        }

        return $value;
    }

    /**
     * Two decimals, cut and not rounded: the price calculation never used more of them.
     *
     * @throws \InvalidArgumentException
     */
    public static function amount(string $value): string
    {
        $amount = trim($value);
        if ($amount === '') {
            return '0.00';
        }
        if (preg_match('/\A(\d{0,10})(?:\.(\d*))?\z/', $amount, $m) !== 1 || $m[1] . ($m[2] ?? '') === '') {
            throw new \InvalidArgumentException('Coupon amount must be a non-negative number.');
        }

        return bcadd($m[1] === '' ? '0' : $m[1], '0.' . ($m[2] ?? '') . '0', 2);
    }

    /**
     * A calendar date as Y-m-d; a time after the date is dropped. Empty means no date.
     *
     * @throws \InvalidArgumentException
     */
    public static function date(?string $value): ?string
    {
        $date = trim((string) $value);
        if ($date === '') {
            return null;
        }
        if (preg_match('/\A(\d{4})-(\d{2})-(\d{2})(?:[T ].*)?\z/', $date, $m) !== 1
            || $m[1] < '1000' // outside the range of a MySQL DATE
            || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])
        ) {
            throw new \InvalidArgumentException('Coupon dates must be calendar dates in Y-m-d format.');
        }

        return "{$m[1]}-{$m[2]}-{$m[3]}";
    }
}
