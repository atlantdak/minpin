<?php

declare(strict_types=1);

namespace MinPin\Core\Identity;

use libphonenumber\PhoneNumberUtil;

/** International calling codes, from the same data PhoneNormalizer reads numbers with. */
final class CallingCode
{
    /** @var array<string, string>|null */
    private static ?array $codes = null;

    /** "+380" for "UA"; '' for a country that has none. */
    public static function of(string $country): string
    {
        return self::all()[strtoupper($country)] ?? '';
    }

    /** @return array<string, string> country => code */
    public static function all(): array
    {
        if (self::$codes === null) {
            self::$codes = [];
            $util        = PhoneNumberUtil::getInstance();
            foreach ($util->getSupportedCallingCodes() as $code) {
                foreach ($util->getRegionCodesForCountryCode($code) as $country) {
                    // "001" is no country: satellite phones and numbers of services.
                    if (preg_match('/^[A-Z]{2}$/', $country) === 1) {
                        self::$codes[$country] = '+' . $code;
                    }
                }
            }
        }

        return self::$codes;
    }
}
