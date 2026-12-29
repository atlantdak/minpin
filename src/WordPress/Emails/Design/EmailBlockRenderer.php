<?php

declare(strict_types=1);

namespace MinPin\WordPress\Emails\Design;

/**
 * Builds a whole email from blocks: nested tables with inline styles, 600px wide
 * on a computer and the full width on a phone, also where media queries are cut.
 */
final class EmailBlockRenderer
{
    private const WIDTH = 600;

    /** Space left and right of the text inside the email. */
    private const PAD_X = 36;

    public function render(EmailLook $look, RenderContext $context): string
    {
        $design  = $look->design;
        $content = [
            'logo'    => !$design->bool('design_logo_hidden'),
            'header'  => !$design->bool('design_heading_hidden') && $context->headingText !== '',
            'content' => true,
            'button'  => !$design->bool('design_button_hidden') && $context->showButton && self::webUrl($context->buttonUrl) !== '',
            'divider' => !$design->bool('design_divider_hidden'),
            'footer'  => !$design->bool('design_footer_hidden') && $context->footerHtml !== '',
        ];
        $blocks = array_values(array_filter(
            $design->list('design_order'),
            static fn (string $block): bool => $content[$block],
        ));

        // Everything between the first and the last block that belongs inside the
        // email is inside; the rest lies on the page around it.
        $inside = array_keys(array_filter(
            $blocks,
            static fn (string $block): bool => !in_array($block, ['logo', 'footer'], true)
                || $design->string("design_{$block}_placement") === 'card',
        ));
        $first  = $inside[0];
        $last   = $inside[count($inside) - 1];

        $above = array_slice($blocks, 0, $first);
        $card  = array_slice($blocks, $first, $last - $first + 1);
        $below = array_slice($blocks, $last + 1);

        $body = $this->table($above, false, $look, $context)
            . $this->table($card, true, $look, $context)
            . $this->table($below, false, $look, $context);

        return $this->document($body, in_array('button', $blocks, true), $look, $context);
    }

    /** An escaped http(s) address, '' for anything else: a relative one means nothing in an email. */
    private static function webUrl(string $url): string
    {
        return preg_match('@^https?://@i', $url) === 1 ? (string) esc_url($url) : '';
    }

    private function document(string $tables, bool $hasButton, EmailLook $look, RenderContext $context): string
    {
        $head = '<meta charset="UTF-8">'
            . '<meta name="viewport" content="width=device-width">';
        if ($look->design->string('design_dark_mode') === 'keep') {
            $head .= '<meta name="color-scheme" content="light">'
                . '<meta name="supported-color-schemes" content="light">';
        }
        $head .= '<title>' . esc_html($context->siteTitle) . '</title>';
        if ($hasButton) {
            // Only a nicety: without it the button keeps its width.
            $head .= '<style>@media only screen and (max-width:480px){#minpin-button{width:100%!important}}</style>';
        }

        // Outlook on Windows does not know max-width: a table only it can see holds the email at 600px.
        $tables = '<!--[if mso]><table role="presentation" width="' . self::WIDTH . '" align="center" cellpadding="0" cellspacing="0" border="0"'
            . ' style="width:' . self::WIDTH . 'px"><tr><td><![endif]-->' . $tables . '<!--[if mso]></td></tr></table><![endif]-->';

        return '<!DOCTYPE html><html lang="' . esc_attr($context->language) . '"' . ($context->rtl ? ' dir="rtl"' : '') . '>'
            . '<head>' . $head . '</head>'
            . '<body style="margin:0;padding:0;background-color:' . $look->page . '">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="' . $look->page . '"'
            . ' style="width:100%;border-collapse:collapse;background-color:' . $look->page . '">'
            . '<tr><td align="center" style="padding:36px 12px 44px">' . $tables . '</td></tr></table>'
            . '</body></html>';
    }

    /** @param list<string> $blocks */
    private function table(array $blocks, bool $inside, EmailLook $look, RenderContext $context): string
    {
        if ($blocks === []) {
            return '';
        }

        $rows = '';
        foreach ($blocks as $block) {
            $rows .= match ($block) {
                'logo'    => $this->logo($inside, $look, $context),
                'header'  => $this->heading($look, $context),
                'content' => $this->content($look, $context),
                'button'  => $this->button($look, $context),
                'divider' => $this->divider($inside, $look, $context),
                'footer'  => $this->footer($inside, $look, $context),
                default   => '',
            };
        }

        $style = 'width:100%;max-width:' . self::WIDTH . 'px;';
        $style .= $inside
            ? 'border-collapse:separate;border-spacing:0;background-color:' . $look->card
                . ';border:1px solid ' . $look->cardBorder
                . ';border-radius:' . $look->design->int('design_card_radius') . 'px;overflow:hidden'
                . ($look->dark ? '' : ';box-shadow:0 1px 4px rgba(0,0,0,0.1)')
            : 'border-collapse:collapse';

        return '<table role="presentation" width="' . self::WIDTH . '" align="center" cellpadding="0" cellspacing="0" border="0"'
            . ($inside ? ' bgcolor="' . $look->card . '"' : '')
            . ' style="' . $style . '">' . $rows . '</table>';
    }

    private function row(string $block, string $html, string $style, RenderContext $context, string $attributes = ''): string
    {
        return '<tr><td' . ($context->annotate ? ' data-minpin-block="' . $block . '"' : '') . $attributes
            . ' style="' . $style . ';' . EmailLook::WRAP . '">' . $html . '</td></tr>';
    }

    private function logo(bool $inside, EmailLook $look, RenderContext $context): string
    {
        $design = $look->design;
        $align  = $design->string('design_logo_align');
        $url    = self::webUrl((string) $context->logoUrl);

        if ($url !== '') {
            $margin = ['left' => '0', 'center' => '0 auto', 'right' => '0 0 0 auto'][$align];
            $html   = '<img src="' . $url . '" width="' . $design->int('design_logo_width') . '" alt="' . esc_attr($context->siteTitle) . '"'
                . ' style="display:block;border:0;height:auto;max-width:100%;margin:' . $margin . '">';
        } else {
            $color = $inside ? $look->text : ContrastColor::on($look->page);
            $html  = '<span style="' . $look->type($color, 22, 600, 1.2, $look->headingFont) . '">' . esc_html($context->siteTitle) . '</span>';
        }
        if ($design->bool('design_logo_link')) {
            $html = '<a href="' . esc_url($context->siteUrl) . '" style="text-decoration:none">' . $html . '</a>';
        }

        // The band and the line of a heading need some air above, a plain heading brings its own.
        $bottom = $design->string('design_heading_style') === 'plain' ? 0 : 22;

        return $this->row(
            'logo',
            $html,
            'padding:' . ($inside ? '28px ' . self::PAD_X . 'px ' . $bottom . 'px' : '0 0 22px') . ';text-align:' . $align,
            $context,
            ' align="' . $align . '"',
        );
    }

    private function heading(EmailLook $look, RenderContext $context): string
    {
        $design  = $look->design;
        $kind    = $design->string('design_heading_style');
        $align   = $design->string('design_heading_align');
        $size    = ['s' => 20, 'm' => 24, 'l' => 28][$design->string('design_heading_size')];
        $padding = ['s' => 18, 'm' => 26, 'l' => 34][$design->string('design_heading_padding')];

        [$color, $style] = match ($kind) {
            'band'  => [
                ContrastColor::on($look->accent),
                'background-color:' . $look->accent . ';padding:' . $padding . 'px ' . self::PAD_X . 'px',
            ],
            'line'  => [
                $look->accent,
                'border-top:4px solid ' . $look->accent . ';padding:' . $padding . 'px ' . self::PAD_X . 'px ' . (int) round($padding * 0.4) . 'px',
            ],
            default => [
                $look->text,
                'padding:' . (int) round($padding * 0.6) . 'px ' . self::PAD_X . 'px ' . (int) round($padding * 0.2) . 'px',
            ],
        };

        return $this->row(
            'header',
            '<h1 style="margin:0;' . $look->type($color, $size, $kind === 'plain' ? 700 : 600, 1.25, $look->headingFont) . '">'
                . esc_html($context->headingText) . '</h1>',
            $style . ';text-align:' . $align,
            $context,
            ' align="' . $align . '"' . ($kind === 'band' ? ' bgcolor="' . $look->accent . '"' : ''),
        );
    }

    private function content(EmailLook $look, RenderContext $context): string
    {
        // Values of placeholders bring links of their own, without a style.
        $html = preg_replace(
            '/<a(?=\s)(?![^>]*\sstyle\s*=)/i',
            '<a style="color:' . $look->link . ';text-decoration:underline"',
            $context->bodyHtml,
        ) ?? $context->bodyHtml;

        return $this->row(
            'content',
            $html,
            'padding:30px ' . self::PAD_X . 'px 12px;' . $look->type($look->text, $look->size()),
            $context,
        );
    }

    /** The colored cell is the button: it stays one where links cannot have a background. */
    private function button(EmailLook $look, RenderContext $context): string
    {
        $design = $look->design;
        $filled = $design->string('design_button_style') === 'filled';
        $full   = $design->string('design_button_width') === 'full';
        $align  = $design->string('design_button_align');
        $radius = $design->int('design_button_radius');

        // Outlook on Windows ignores the padding of a link, the cell brings it there.
        $cell = 'mso-padding-alt:12px 26px;border:2px solid ' . $look->button . ';border-radius:' . $radius . 'px'
            . ($filled ? ';background-color:' . $look->button : '');
        $html = '<table role="presentation" id="minpin-button"' . ($full ? ' width="100%"' : '') . ' cellpadding="0" cellspacing="0" border="0"'
            . ' style="display:inline-table;border-collapse:separate' . ($full ? ';width:100%' : '') . '"><tr>'
            . '<td align="center"' . ($filled ? ' bgcolor="' . $look->button . '"' : '') . ' style="' . $cell . '">'
            . '<a href="' . self::webUrl($context->buttonUrl) . '" style="display:block;padding:12px 26px;'
            . $look->type($filled ? ContrastColor::on($look->button) : $look->button, $look->size(), 600, 1.2)
            . ';text-decoration:none">' . esc_html($design->buttonLabel()) . '</a></td></tr></table>';

        if ($context->cancelUntil !== null && $context->cancelUntil !== '') {
            $html .= '<div style="margin-top:10px;' . $look->type($look->mutedText, $look->size(-2), 400, 1.5) . '">'
                . esc_html($context->cancelUntil) . '</div>';
        }

        return $this->row(
            'button',
            $html,
            'padding:4px ' . self::PAD_X . 'px 28px;text-align:' . $align,
            $context,
            ' align="' . $align . '"',
        );
    }

    private function divider(bool $inside, EmailLook $look, RenderContext $context): string
    {
        $space = ['s' => 8, 'm' => 16, 'l' => 26][$look->design->string('design_divider_space')];

        return $this->row(
            'divider',
            '<div style="height:0;border-top:' . $look->design->int('design_divider_thickness') . 'px solid ' . $look->divider
                . ';line-height:0;font-size:0">&nbsp;</div>',
            'padding:' . $space . 'px ' . ($inside ? self::PAD_X : 0) . 'px',
            $context,
        );
    }

    private function footer(bool $inside, EmailLook $look, RenderContext $context): string
    {
        $align = $look->design->string('design_footer_align');

        return $this->row(
            'footer',
            $context->footerHtml,
            'padding:' . ($inside ? '18px ' . self::PAD_X . 'px 26px' : '22px 0 0') . ';'
                . $look->type($look->footer, 12, 400, 1.6) . ';text-align:' . $align,
            $context,
            ' align="' . $align . '"',
        );
    }
}
