<?php

declare(strict_types=1);

namespace MinPin\WordPress\Emails\Design;

/**
 * The design turned into what the blocks print: final colors and text styles.
 */
final class EmailLook
{
    /** Breaks a long address or link where it has to, so that it does not stretch the email on a phone. */
    public const WRAP = 'overflow-wrap:anywhere;word-break:break-word';

    public readonly string $page;

    public readonly string $card;

    public readonly string $cardBorder;

    public readonly string $text;

    /** Labels and notes. */
    public readonly string $mutedText;

    public readonly string $link;

    public readonly string $accent;

    public readonly string $button;

    public readonly string $divider;

    public readonly string $footer;

    public readonly string $font;

    public readonly string $headingFont;

    public readonly bool $dark;

    /** @param ColorMapper|null $colors null → the colors as they are */
    public function __construct(public readonly EmailDesign $design, ?ColorMapper $colors = null)
    {
        if ($colors === null || $design->string('design_dark_mode') === 'keep') {
            $colors = new ColorMapper();
        }
        $this->dark = $colors->isDark();

        $this->page       = $colors->map($design->color('email_bg_color'), 'page');
        $this->card       = $colors->map($design->color('email_body_bg_color'), 'bg');
        $this->cardBorder = $this->dark ? Hex::mix($this->card, '#ffffff', 0.1) : Hex::mix($this->page, '#000000', 0.1);
        $this->text       = $colors->map($design->color('email_text_color'), 'text');
        $this->mutedText  = Hex::mix($this->text, $this->card, 0.35);
        $this->link       = $colors->map($design->color('design_text_link_color'), 'accent');
        $this->accent     = $colors->map($design->color('email_base_color'), 'accent');
        $this->button     = $colors->map($design->color('design_button_color'), 'accent');
        $this->divider    = $this->dark ? Hex::mix($this->card, '#ffffff', 0.14) : $design->color('design_divider_color');
        $this->footer     = $colors->map($design->color('design_footer_color'), 'text');

        $this->font        = FontStacks::get($design->string('design_font'));
        $headingFont       = $design->string('design_heading_font');
        $this->headingFont = $headingFont === 'same' ? $this->font : FontStacks::get($headingFont);
    }

    /** Text size plus or minus some pixels. */
    public function size(int $delta = 0): int
    {
        return $this->design->int('design_text_size') + $delta;
    }

    /**
     * Written out in full: Outlook on Windows knows neither the short "font" nor
     * a line height without a unit.
     */
    public function type(string $color, int $size, int $weight = 400, ?float $lineHeight = null, ?string $font = null): string
    {
        $lineHeight ??= $this->design->string('design_text_line_height') === 'relaxed' ? 1.65 : 1.5;

        return sprintf(
            'color:%s;font-family:%s;font-size:%dpx;font-weight:%d;line-height:%dpx',
            $color,
            $font ?? $this->font,
            $size,
            $weight,
            (int) round($size * $lineHeight),
        );
    }

    /** Inline style of a paragraph of the email text. */
    public function paragraph(): string
    {
        return sprintf('margin:0 0 %dpx;%s', (int) round($this->size() * 0.95), $this->type($this->text, $this->size()));
    }
}
