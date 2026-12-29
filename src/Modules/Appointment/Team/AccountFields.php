<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Team;

use MinPin\WordPress\Rest\ErrorFactory;
use WP_Error;

/** A name and an email as an account may have them. */
final class AccountFields
{
    private const NAME_MAX = 100;

    public static function name(string $text): string|WP_Error
    {
        $name = sanitize_text_field($text);

        return $name !== '' && mb_strlen($name) <= self::NAME_MAX
            ? $name
            : self::invalid('name', __('Enter a name of up to 100 characters.', 'minpin'));
    }

    public static function email(string $text): string|WP_Error
    {
        $email = trim($text);

        return strlen($email) <= 100 && is_email($email) !== false && sanitize_email($email) === $email
            ? $email
            : self::invalid('email', __('Enter a valid email address.', 'minpin'));
    }

    public static function invalid(string $field, string $message): WP_Error
    {
        return ErrorFactory::custom('minpin_account_field_invalid', $message, 400, ['field' => $field]);
    }
}
