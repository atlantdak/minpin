<?php

declare(strict_types=1);

namespace MinPin\WordPress\Emails\Design;

/**
 * Turns a color of the design into the one that is shown. Emails get the colors
 * as they are; the dark preview puts DarkModeApproximation here.
 */
class ColorMapper
{
    /** @param 'page'|'bg'|'text'|'accent' $role */
    public function map(string $hex, string $role): string
    {
        return $hex;
    }

    public function isDark(): bool
    {
        return false;
    }
}
