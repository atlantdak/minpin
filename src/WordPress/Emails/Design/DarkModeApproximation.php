<?php

declare(strict_types=1);

namespace MinPin\WordPress\Emails\Design;

/**
 * Rough model of how Apple Mail and Outlook re-color a light email in dark mode.
 * For the preview only: no email is sent with these colors.
 */
final class DarkModeApproximation extends ColorMapper
{
    public function map(string $hex, string $role): string
    {
        $light = Hex::luminance($hex);

        return match ($role) {
            'page'   => $light > 0.45 ? '#000000' : $hex,
            'bg'     => $light > 0.45 ? Hex::mix('#1c1c1e', $hex, 0.06) : Hex::mix($hex, '#000000', 0.15),
            'text'   => $light < 0.3 ? Hex::mix('#e8e8ea', $hex, 0.12) : $hex,
            'accent' => match (true) {
                $light < 0.02 => '#e8e8ea',
                $light < 0.08 => Hex::mix($hex, '#ffffff', 0.35),
                default       => $hex,
            },
            default  => $hex,
        };
    }

    public function isDark(): bool
    {
        return true;
    }
}
