<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Rest\Shared;

use MinPin\WordPress\Rest\ErrorFactory;
use WP_Error;

/** Checks of one request value. The answer is the value to store, or null when it is refused. */
final class FieldRules
{
    /** What an int column holds. */
    public const MAX_INT = 2147483647;

    public static function whole(mixed $value, int $min = 0, int $max = self::MAX_INT): ?int
    {
        $number = is_int($value) || is_string($value) ? filter_var($value, FILTER_VALIDATE_INT) : false;

        return $number !== false && $number >= $min && $number <= $max ? $number : null;
    }

    /** #rgb or #rrggbb. */
    public static function color(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^#(?:[0-9a-f]{3}){1,2}$/iD', $value) === 1 ? $value : null;
    }

    public static function flag(mixed $value): ?bool
    {
        return is_bool($value) || is_int($value) || is_string($value)
            ? filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE)
            : null;
    }

    /** An http(s) address of a picture; null and '' mean none and answer ''. */
    public static function imageUrl(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return is_string($value) && mb_strlen($value) <= 500 && preg_match('~^https?://[^\s"\'<>\\\\]+$~iD', $value) === 1 ? $value : null;
    }

    public static function refuseImage(string $field): WP_Error
    {
        return self::refuse($field, __('Choose a picture from the media library.', 'minpin'));
    }

    public static function refuse(string $field, string $message): WP_Error
    {
        return ErrorFactory::custom('rest_invalid_param', $message, 400, ['params' => [$field]]);
    }

    public static function refuseColor(): WP_Error
    {
        return self::refuse('color', __('Choose a colour like #1788FB.', 'minpin'));
    }

    public static function refuseOrder(): WP_Error
    {
        return self::refuse('sort_order', __('Sort order must be a whole number, 0 or more.', 'minpin'));
    }

    /**
     * The colour, the order and the photo of a catalog record.
     *
     * @param array<string, mixed> $payload
     */
    public static function checkCommon(array $payload): ?WP_Error
    {
        if (array_key_exists('color', $payload) && self::color($payload['color']) === null) {
            return self::refuseColor();
        }
        if (array_key_exists('sort_order', $payload) && self::whole($payload['sort_order']) === null) {
            return self::refuseOrder();
        }
        if (array_key_exists('avatar_url', $payload) && self::imageUrl($payload['avatar_url']) === null) {
            return self::refuseImage('avatar_url');
        }

        return null;
    }
}
