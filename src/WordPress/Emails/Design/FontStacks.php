<?php

declare(strict_types=1);

namespace MinPin\WordPress\Emails\Design;

/**
 * Only fonts that email apps already have. Names are not quoted, which CSS
 * allows, so a stack can stand in a style attribute as it is.
 */
final class FontStacks
{
    private const STACKS = [
        'helvetica' => 'Helvetica Neue, Helvetica, Roboto, Arial, sans-serif',
        'system'    => '-apple-system, BlinkMacSystemFont, Segoe UI, Roboto, Helvetica, Arial, sans-serif',
        'georgia'   => 'Georgia, Times New Roman, Times, serif',
        'trebuchet' => 'Trebuchet MS, Lucida Grande, Tahoma, sans-serif',
        'verdana'   => 'Verdana, Geneva, Tahoma, sans-serif',
    ];

    public static function get(string $font): string
    {
        return self::STACKS[$font] ?? self::STACKS['helvetica'];
    }
}
