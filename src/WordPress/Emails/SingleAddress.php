<?php

declare(strict_types=1);

namespace MinPin\WordPress\Emails;

/**
 * An address typed by a visitor, checked to be one address for wp_mail() too.
 *
 * "<a@a.com>,<b@b.com>,x"@c.com is one valid address by the standard, but wp_mail() cuts its text at the
 * commas and writes to a@a.com and b@b.com.
 */
final class SingleAddress
{
    public static function isValid(string $address): bool
    {
        return strpbrk($address, "\",;:<>()[]\\ \t\r\n") === false
            && filter_var($address, FILTER_VALIDATE_EMAIL) !== false
            && is_email($address) !== false;
    }
}
