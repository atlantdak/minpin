<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\FormLayout;

/** A colour of the booking form, and what can be read on it. */
final class FormColor
{
    /** WCAG contrast for text. */
    private const READABLE = 4.5;

    public function __construct(
        private readonly int $red,
        private readonly int $green,
        private readonly int $blue,
    ) {
    }

    /** "#2a6" or "#22aa66". */
    public static function parse(string $hex): ?self
    {
        $hex = ltrim($hex, '#');
        if (preg_match('/^[0-9a-f]{3}$/iD', $hex) === 1) {
            $hex = (string) preg_replace('/(.)/', '$1$1', $hex);
        }
        if (preg_match('/^[0-9a-f]{6}$/iD', $hex) !== 1) {
            return null;
        }

        return new self((int) hexdec(substr($hex, 0, 2)), (int) hexdec(substr($hex, 2, 2)), (int) hexdec(substr($hex, 4, 2)));
    }

    public function hex(): string
    {
        return sprintf('#%02x%02x%02x', $this->red, $this->green, $this->blue);
    }

    public function mix(self $other, float $share): self
    {
        $part = static fn (int $a, int $b): int => (int) round($a + ($b - $a) * $share);

        return new self($part($this->red, $other->red), $part($this->green, $other->green), $part($this->blue, $other->blue));
    }

    /** White is what reads best on it. */
    public function isDark(): bool
    {
        return $this->contrast(new self(255, 255, 255)) >= $this->contrast(new self(0, 0, 0));
    }

    /** This colour, made darker or lighter until it can be read as text there. */
    public function readableOn(self $back): self
    {
        $end   = $back->isDark() ? new self(255, 255, 255) : new self(0, 0, 0);
        $color = $this;
        for ($share = 0.1; $color->contrast($back) < self::READABLE && $share <= 1.0; $share += 0.1) {
            $color = $this->mix($end, $share);
        }

        return $color->contrast($back) < self::READABLE ? $end : $color;
    }

    /** White or the dark text of the form; plain black when neither of them reads well. */
    public function textOn(): self
    {
        $white = new self(255, 255, 255);

        return $this->contrast($white) >= self::READABLE ? $white : (new self(31, 41, 55))->readableOn($this);
    }

    private function contrast(self $other): float
    {
        $one = $this->light() + 0.05;
        $two = $other->light() + 0.05;

        return max($one, $two) / min($one, $two);
    }

    private function light(): float
    {
        [$red, $green, $blue] = array_map(static function (int $channel): float {
            $c = $channel / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, [$this->red, $this->green, $this->blue]);

        return 0.2126 * $red + 0.7152 * $green + 0.0722 * $blue;
    }
}
