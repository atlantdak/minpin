<?php

declare(strict_types=1);

namespace MinPin\WordPress\Emails\Design;

use MinPin\WordPress\Brand\Brand;

/**
 * The four ready styles. A style sets colors, fonts, shapes and which blocks
 * show; it leaves alone the logo picture, the words of the button and the
 * footer, the order of blocks and the dark mode choice.
 */
final class EmailDesignPresets
{
    /** The look of a site that has never chosen one. */
    public const STANDARD = 'calm';

    private const KEPT = [
        'design_order'        => true,
        'design_logo_id'      => true,
        'design_button_label' => true,
        'design_dark_mode'    => true,
    ];

    /** What differs from Classic. */
    private const STYLES = [
        'classic' => [],
        'calm'    => [
            'design_card_radius'     => 12,
            'design_logo_align'      => 'left',
            'design_logo_placement'  => 'card',
            'design_heading_style'   => 'line',
            'design_heading_size'    => 'm',
            'design_text_link_color' => '#3858e9',
            'design_text_size'       => 15,
            'design_button_color'    => '#3858e9',
            'design_button_radius'   => 8,
            'design_divider_color'   => '#e2e9f6',
            'design_footer_color'    => '#667a6d',
            'email_base_color'       => '#3858e9',
            'email_bg_color'         => '#edf2fa',
            'email_body_bg_color'    => '#ffffff',
            'email_text_color'       => '#2b3a30',
        ],
        'blush' => [
            'design_heading_font'    => 'georgia',
            'design_card_radius'     => 16,
            'design_heading_align'   => 'center',
            'design_heading_padding' => 'l',
            'design_text_link_color' => '#a9566a',
            'design_text_size'       => 15,
            'design_button_color'    => '#a9566a',
            'design_button_radius'   => 24,
            'design_button_align'    => 'center',
            'design_divider_color'   => '#efe3df',
            'design_footer_color'    => '#8d7a7d',
            'email_base_color'       => '#a9566a',
            'email_bg_color'         => '#f6eeeb',
            'email_body_bg_color'    => '#fffdfc',
            'email_text_color'       => '#4a3a3d',
        ],
        'studio' => [
            'design_card_radius'      => 0,
            'design_logo_align'       => 'left',
            'design_logo_placement'   => 'card',
            'design_heading_style'    => 'plain',
            'design_heading_padding'  => 's',
            'design_text_link_color'  => '#111111',
            'design_text_size'        => 15,
            'design_details_layout'   => 'list',
            'design_details_tint'     => false,
            'design_button_style'     => 'outline',
            'design_button_color'     => '#111111',
            'design_button_radius'    => 0,
            'design_divider_hidden'   => false,
            'design_divider_color'    => '#e6e6e6',
            'design_footer_align'     => 'left',
            'design_footer_placement' => 'card',
            'email_base_color'        => '#111111',
            'email_bg_color'          => '#ffffff',
            'email_body_bg_color'     => '#ffffff',
            'email_text_color'        => '#2f2f2f',
        ],
    ];

    /** @return array<string, array{label: string, description: string, values: array<string, mixed>}> by style */
    public function all(): array
    {
        $words = [
            'classic' => [__('Classic', 'minpin'), sprintf(/* translators: %s: name of the product. */ __('A color band on top, as in the first %s emails.', 'minpin'), Brand::name())],
            'calm'    => [__('Calm', 'minpin'), __('Quiet and clear. Suits clinics.', 'minpin')],
            'blush'   => [__('Blush', 'minpin'), __('Warm and soft. Suits salons and spas.', 'minpin')],
            'studio'  => [__('Studio', 'minpin'), __('Black and white, no frills.', 'minpin')],
        ];

        $out = [];
        foreach ($words as $style => [$label, $description]) {
            $out[$style] = ['label' => $label, 'description' => $description, 'values' => $this->values($style)];
        }

        return $out;
    }

    /** @return array<string, mixed> design_* and email_*_color keys; an unknown style is Classic */
    public function values(string $style): array
    {
        $style = isset(self::STYLES[$style]) ? $style : 'classic';

        return array_merge(
            array_diff_key(EmailDesign::DEFAULTS, self::KEPT),
            EmailDesign::COLOR_DEFAULTS,
            self::STYLES[$style],
            $style === self::STANDARD ? self::brandColors() : [],
            ['design_style' => $style],
        );
    }

    /** @return array<string, string> Calm is written in the product's own color; another brand puts its color there */
    private static function brandColors(): array
    {
        $palette = Brand::current()->palette();
        if ($palette->isInStyles()) {
            return [];
        }
        ['fill' => $color, 'tint' => $tint] = $palette->light;

        return [
            'design_text_link_color' => $color,
            'design_button_color'    => $color,
            'design_divider_color'   => Hex::mix('#ffffff', $color, 0.15),
            'design_footer_color'    => '#5f6368',
            'email_base_color'       => $color,
            'email_bg_color'         => $tint,
        ];
    }
}
