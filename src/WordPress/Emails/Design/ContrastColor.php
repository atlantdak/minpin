<?php

declare(strict_types=1);

namespace MinPin\WordPress\Emails\Design;

/**
 * Text color that stays readable on a background.
 */
final class ContrastColor
{
    public static function on(string $background): string
    {
        [$red, $green, $blue] = Hex::rgb($background);

        return ($red * 299 + $green * 587 + $blue * 114) / 1000 > 155 ? '#202020' : '#ffffff';
    }
}
