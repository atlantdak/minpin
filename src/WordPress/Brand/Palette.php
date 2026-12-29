<?php

declare(strict_types=1);

namespace MinPin\WordPress\Brand;

use MinPin\WordPress\Emails\Design\Hex;

/**
 * Colors of the interface made from one brand color. A color that would be hard to read is made
 * darker or lighter, so any color can be given. Four roles, the same as in admin-spa.css:
 * fill is under white text, tint is a soft background, ink is text, mark is a line or a dot.
 */
final class Palette
{
    /** The color the style sheets are written in: for it they stay as they are. */
    public const IN_STYLES = '#3858e9';

    /** WCAG AA for text. */
    private const TEXT = 4.5;

    /** WCAG AA for the edge of a button. */
    private const SHAPE = 3.0;

    /** Backgrounds of the light theme that text of the brand color stands on. */
    private const LIGHT = ['#ffffff', '#f3f4f3', '#e5e7e5'];

    /** Of the dark one: a card and a row in it. */
    private const DARK = ['#1f231f', '#2a2e2a'];

    /** @var array{fill: string, tint: string, ink: string, mark: string} */
    public readonly array $light;

    /** @var array{fill: string, tint: string, ink: string, mark: string} */
    public readonly array $dark;

    public function __construct(private readonly string $color)
    {
        $fill = self::fit($color, ['#ffffff'], self::TEXT, '#000000');
        $tint = Hex::mix('#ffffff', $fill, 0.1);
        $ink  = self::fit(Hex::mix($fill, '#000000', 0.2), [$tint, ...self::LIGHT], self::TEXT, '#000000');

        $this->light = ['fill' => $fill, 'tint' => $tint, 'ink' => $ink, 'mark' => $fill];

        $fill = self::fit($fill, [self::DARK[0]], self::SHAPE, '#ffffff');
        $tint = Hex::mix(self::DARK[0], $fill, 0.2);
        $on   = [$tint, ...self::DARK];
        $mark = self::fit($color, $on, self::TEXT, '#ffffff');
        $ink  = self::fit(Hex::mix($mark, '#ffffff', 0.2), $on, self::TEXT, '#ffffff');

        $this->dark = ['fill' => $fill, 'tint' => $tint, 'ink' => $ink, 'mark' => $mark];
    }

    public function isInStyles(): bool
    {
        return $this->color === self::IN_STYLES;
    }

    /** Goes after admin-spa.css, with its selectors; '' when nothing changes. */
    public function adminCss(): string
    {
        if ($this->isInStyles()) {
            return '';
        }
        $light = self::declarations('--brand-', $this->light);
        $dark  = self::declarations('--brand-', $this->dark);

        return ":root{{$light}}@media (prefers-color-scheme:dark){:root:not([data-theme=\"light\"]){{$dark}}}:root[data-theme=\"dark\"]{{$dark}}";
    }

    /** Goes after the style sheet of the booking form, which has no dark theme. */
    public function formCss(): string
    {
        return $this->isInStyles() ? '' : ':root{' . self::declarations('--baf-', [
            'primary'       => $this->light['fill'],
            'primary-hover' => $this->light['ink'],
            'primary-light' => $this->light['tint'],
            'border-focus'  => $this->light['fill'],
        ]) . '}';
    }

    public static function contrast(string $a, string $b): float
    {
        $light = max(Hex::luminance($a), Hex::luminance($b));
        $dark  = min(Hex::luminance($a), Hex::luminance($b));

        return ($light + 0.05) / ($dark + 0.05);
    }

    /**
     * The color itself when it is readable on all backgrounds, else the nearest one on the way to $toward.
     *
     * @param list<string> $backgrounds
     */
    private static function fit(string $color, array $backgrounds, float $ratio, string $toward): string
    {
        for ($step = 0; $step < 100; $step++) {
            $try = Hex::mix($color, $toward, $step / 100);
            if (min(array_map(static fn (string $background): float => self::contrast($try, $background), $backgrounds)) >= $ratio) {
                return $try;
            }
        }

        return $toward;
    }

    /** @param array<string, string> $values */
    private static function declarations(string $prefix, array $values): string
    {
        return implode('', array_map(static fn (string $name, string $value): string => "{$prefix}{$name}:{$value};", array_keys($values), $values));
    }
}
