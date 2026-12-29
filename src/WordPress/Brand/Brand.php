<?php

declare(strict_types=1);

namespace MinPin\WordPress\Brand;

use MinPin\Core\Addons\AddonHook;
use MinPin\WordPress\Emails\Design\Hex;

/**
 * The brand people see: name, logo and main color. The product's own one is the constants here;
 * the filter "minpin_brand" puts another one over it. Described in docs/branding.md.
 */
final class Brand
{
    public const NAME = 'MinPin';

    public const COLOR = '#3858e9';

    public const FILTER = 'minpin_brand';

    private function __construct(
        /** Plain text, never empty. */
        public readonly string $name,
        /** Web address of a picture of any proportions; '' when there is none. */
        public readonly string $logo,
        /** Web address of a square picture; '' when there is none. */
        public readonly string $icon,
        /** "#rrggbb" as it was given: what is shown is in palette(). */
        public readonly string $color,
    ) {
    }

    public static function current(): self
    {
        $given = AddonHook::read(self::FILTER) ?? [];
        $name  = $given['name'] ?? null;
        $name  = is_string($name) ? trim((string) preg_replace('/\s+/u', ' ', wp_strip_all_tags($name))) : '';

        return new self(
            $name !== '' ? $name : self::NAME,
            self::webAddress($given['logo'] ?? null),
            self::webAddress($given['icon'] ?? null),
            Hex::normalize($given['color'] ?? null) ?? self::COLOR,
        );
    }

    public static function name(): string
    {
        return self::current()->name;
    }

    /** The mascot belongs to the product: it never stands next to another name or logo. */
    public function hasMascot(): bool
    {
        return $this->name === self::NAME && $this->logo === '' && $this->icon === '';
    }

    public function palette(): Palette
    {
        return new Palette($this->color);
    }

    /** First letters of the first two words, conjunctions of one letter left out. */
    public function initials(): string
    {
        preg_match_all('/(?<![\p{L}\p{N}\'’])(?!\p{Ll}(?![\p{L}\p{N}]))[\p{L}\p{N}]/u', $this->name, $letters);

        return mb_strtoupper(implode('', array_slice($letters[0], 0, 2)) ?: mb_substr($this->name, 0, 1));
    }

    /** The letters as a picture, for a brand without a square icon. */
    public function sign(): string
    {
        // The dark fill is the one that stands out on both themes.
        return self::svg(sprintf(
            '<rect width="40" height="40" rx="10" fill="%s"/>%s',
            $this->palette()->dark['fill'],
            $this->letters(18, '#ffffff'),
        ));
    }

    /** The letters alone: WordPress paints every fill of a menu icon in one color. */
    public function menuSign(): string
    {
        return self::svg($this->letters(24, '#a7aaad'));
    }

    /** An email shows it, so SVG and pictures of an unknown kind are left out. */
    public function emailLogo(): string
    {
        return preg_match('/\.(?:png|jpe?g|gif|webp)$/i', (string) wp_parse_url($this->logo, PHP_URL_PATH)) === 1 ? $this->logo : '';
    }

    private function letters(int $size, string $fill): string
    {
        return sprintf(
            '<text x="20" y="20" dy=".35em" text-anchor="middle" font-family="system-ui,sans-serif" font-weight="600" font-size="%d" fill="%s">%s</text>',
            $size,
            $fill,
            htmlspecialchars($this->initials(), ENT_XML1 | ENT_QUOTES),
        );
    }

    private static function svg(string $body): string
    {
        return 'data:image/svg+xml;base64,' . base64_encode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 40 40">' . $body . '</svg>');
    }

    private static function webAddress(mixed $url): string
    {
        return is_string($url) ? esc_url_raw(trim($url), ['http', 'https']) : '';
    }
}
