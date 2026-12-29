<?php

declare(strict_types=1);

namespace MinPin\Core\Identity;

use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;

class PhoneNormalizer
{
    private PhoneNumberUtil $util;

    public function __construct(?PhoneNumberUtil $util = null)
    {
        $this->util = $util ?? PhoneNumberUtil::getInstance();
    }

    public function normalize(?string $raw, string $defaultRegion = 'US'): ?string
    {
        if ($raw === null) {
            return null;
        }
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }

        try {
            $parsed = $this->util->parse($trimmed, $defaultRegion);
        } catch (NumberParseException) {
            return null;
        }

        if (!$this->util->isValidNumber($parsed)) {
            return null;
        }

        return $this->util->format($parsed, PhoneNumberFormat::E164);
    }

    /**
     * A number typed next to a chosen country, for people to read and call: "067 123 45 67" with UA is
     * "+380 67 123 4567". One the library does not know keeps its digits after the code of the country.
     */
    public function international(string $typed, string $country): string
    {
        $typed = trim($typed);
        try {
            $parsed = $this->util->parse($typed, $country);
            if ($this->util->isValidNumber($parsed)) {
                return $this->util->format($parsed, PhoneNumberFormat::INTERNATIONAL);
            }
        } catch (NumberParseException) {
            // Kept as typed below.
        }

        return str_starts_with($typed, '+') ? $typed : trim(CallingCode::of($country) . ' ' . $typed);
    }

    /** "UA" for "+380501234567"; null for a number of no country, e.g. of a satellite network. */
    public function country(string $e164): ?string
    {
        try {
            $region = $this->util->getRegionCodeForNumber($this->util->parse($e164));
        } catch (NumberParseException) {
            return null;
        }

        return $region !== null && preg_match('/^[A-Z]{2}$/', $region) === 1 ? $region : null;
    }
}
