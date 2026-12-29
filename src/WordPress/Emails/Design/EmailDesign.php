<?php

declare(strict_types=1);

namespace MinPin\WordPress\Emails\Design;

use MinPin\WordPress\Emails\PlainText;

/**
 * The look shared by all emails: every design_* key plus the four older color options.
 * Values are always valid — whatever a saved option holds, a bad value becomes
 * the Classic one, so the renderer may print them into styles.
 */
final class EmailDesign
{
    public const BLOCKS = ['logo', 'header', 'content', 'button', 'divider', 'footer'];

    public const DETAILS_ROWS = ['service', 'when', 'employee', 'location', 'price'];

    public const BUTTON_LABEL_MAX_LENGTH = 40;

    /** Classic. An empty button label means the standard words in the site language. */
    public const DEFAULTS = [
        'design_style'             => 'classic',
        'design_order'             => self::BLOCKS,
        'design_font'              => 'helvetica',
        'design_heading_font'      => 'same',
        'design_card_radius'       => 3,
        'design_dark_mode'         => 'adapt',
        'design_logo_hidden'       => false,
        'design_logo_link'         => true,
        'design_logo_id'           => 0,
        'design_logo_width'        => 160,
        'design_logo_align'        => 'center',
        'design_logo_placement'    => 'page',
        'design_heading_hidden'    => false,
        'design_heading_style'     => 'band',
        'design_heading_align'     => 'left',
        'design_heading_size'      => 'l',
        'design_heading_padding'   => 'm',
        'design_text_link_color'   => '#557da1',
        'design_text_size'         => 14,
        'design_text_line_height'  => 'relaxed',
        'design_details_layout'    => 'card',
        'design_details_tint'      => true,
        'design_details_rows'      => self::DETAILS_ROWS,
        'design_button_hidden'     => false,
        'design_button_label'      => '',
        'design_button_style'      => 'filled',
        'design_button_width'      => 'auto',
        'design_button_align'      => 'left',
        'design_button_color'      => '#557da1',
        'design_button_radius'     => 3,
        'design_divider_hidden'    => true,
        'design_divider_color'     => '#e4e4e4',
        'design_divider_thickness' => 1,
        'design_divider_space'     => 'm',
        'design_footer_hidden'     => false,
        'design_footer_color'      => '#8a8a8a',
        'design_footer_align'      => 'center',
        'design_footer_placement'  => 'page',
    ];

    /** The older color options (without the "minpin_" prefix) and their defaults. */
    public const COLOR_DEFAULTS = [
        'email_base_color'    => '#557da1',
        'email_bg_color'      => '#f5f5f5',
        'email_body_bg_color' => '#fdfdfd',
        'email_text_color'    => '#505050',
    ];

    /** Allowed values of every choice, the default included. */
    public const CHOICES = [
        'design_style'            => ['classic', 'calm', 'blush', 'studio'],
        'design_font'             => ['helvetica', 'system', 'georgia', 'trebuchet', 'verdana'],
        'design_heading_font'     => ['same', 'helvetica', 'system', 'georgia', 'trebuchet', 'verdana'],
        'design_dark_mode'        => ['adapt', 'keep'],
        'design_logo_align'       => ['left', 'center', 'right'],
        'design_logo_placement'   => ['page', 'card'],
        'design_heading_style'    => ['band', 'line', 'plain'],
        'design_heading_align'    => ['left', 'center', 'right'],
        'design_heading_size'     => ['s', 'm', 'l'],
        'design_heading_padding'  => ['s', 'm', 'l'],
        'design_text_line_height' => ['normal', 'relaxed'],
        'design_details_layout'   => ['card', 'list'],
        'design_button_style'     => ['filled', 'outline'],
        'design_button_width'     => ['auto', 'full'],
        'design_button_align'     => ['left', 'center', 'right'],
        'design_divider_space'    => ['s', 'm', 'l'],
        'design_footer_align'     => ['left', 'center', 'right'],
        'design_footer_placement' => ['page', 'card'],
    ];

    /** Smallest and largest value of every number. */
    public const RANGES = [
        'design_card_radius'       => [0, 24],
        'design_logo_id'           => [0, 2147483647],
        'design_logo_width'        => [60, 280],
        'design_text_size'         => [14, 16],
        'design_button_radius'     => [0, 24],
        'design_divider_thickness' => [1, 4],
    ];

    /** @var array<string, mixed> design_* */
    private readonly array $values;

    /** @var array<string, string> */
    private readonly array $colors;

    /**
     * @param array<string, mixed> $values design_* keys, missing ones are Classic
     * @param array<string, mixed> $colors email_*_color keys, missing ones are defaults
     */
    public function __construct(array $values = [], array $colors = [])
    {
        $this->values = self::normalizeAll($values);

        $valid = [];
        foreach (self::COLOR_DEFAULTS as $key => $default) {
            $valid[$key] = Hex::normalize($colors[$key] ?? null) ?? $default;
        }
        $this->colors = $valid;
    }

    /**
     * @param array<array-key, mixed> $values
     * @return array<string, mixed> every design_* key, nothing else
     */
    public static function normalizeAll(array $values): array
    {
        $out = [];
        foreach (self::DEFAULTS as $key => $default) {
            $out[$key] = array_key_exists($key, $values) ? self::normalize($key, $values[$key]) : $default;
        }

        return $out;
    }

    /** The value when it is valid for the key, the Classic one otherwise. */
    public static function normalize(string $key, mixed $value): mixed
    {
        $default = self::DEFAULTS[$key];

        if (isset(self::CHOICES[$key])) {
            return in_array($value, self::CHOICES[$key], true) ? $value : $default;
        }
        if (isset(self::RANGES[$key])) {
            [$min, $max] = self::RANGES[$key];

            return is_int($value) && $value >= $min && $value <= $max ? $value : $default;
        }
        if (is_bool($default)) {
            return is_bool($value) ? $value : $default;
        }
        if ($key === 'design_order') {
            return is_array($value) && self::isFullOrder($value) ? array_values($value) : $default;
        }
        if ($key === 'design_details_rows') {
            // In the order they are shown, whatever order they came in.
            return is_array($value)
                ? array_values(array_filter(self::DETAILS_ROWS, static fn (string $row): bool => in_array($row, $value, true)))
                : $default;
        }
        if ($key === 'design_button_label') {
            $label = is_string($value) ? PlainText::sanitizeLine($value) : '';

            return mb_strlen($label) <= self::BUTTON_LABEL_MAX_LENGTH ? $label : $default;
        }

        // Colors are kept as saved ("#abc" too): the settings screen reads them back.
        return Hex::normalize($value) !== null ? $value : $default;
    }

    /** @param array<array-key, mixed> $order */
    public static function isFullOrder(array $order): bool
    {
        if (count($order) !== count(self::BLOCKS)) {
            return false;
        }
        foreach (self::BLOCKS as $block) {
            if (!in_array($block, $order, true)) {
                return false;
            }
        }

        return true;
    }

    public function string(string $key): string
    {
        return (string) $this->values[$key];
    }

    public function int(string $key): int
    {
        return (int) $this->values[$key];
    }

    public function bool(string $key): bool
    {
        return (bool) $this->values[$key];
    }

    /** @return list<string> */
    public function list(string $key): array
    {
        return $this->values[$key];
    }

    /** "#rrggbb" of a design_*_color or an email_*_color key. */
    public function color(string $key): string
    {
        return $this->colors[$key] ?? (string) Hex::normalize($this->values[$key]);
    }

    /** Plain text, never empty. */
    public function buttonLabel(): string
    {
        $label = $this->string('design_button_label');

        return $label !== '' ? $label : self::standardButtonLabel();
    }

    public static function standardButtonLabel(): string
    {
        return __('Cancel booking', 'minpin');
    }
}
