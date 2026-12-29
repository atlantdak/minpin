<?php

declare(strict_types=1);

namespace MinPin\WordPress\Admin\Standalone;

use MinPin\WordPress\Admin\BrandIcons;

/** An HTML page without the theme: only the scripts and styles named here get into it. */
final class StandalonePage
{
    private readonly string $nonce;

    public function __construct()
    {
        $this->nonce = bin2hex(random_bytes(16));
    }

    /**
     * @param list<string> $styles  handles; their dependencies come with them
     * @param list<string> $scripts
     * @param bool         $media   the page opens the Media Library
     */
    public function send(int $status, string $title, string $body, array $styles, array $scripts = [], string $themeAttribute = '', bool $media = false): void
    {
        status_header($status);
        header('Content-Type: text/html; charset=' . get_option('blog_charset', 'UTF-8'));
        foreach ($this->headers($media) as $name => $value) {
            header($name . ': ' . $value);
        }

        $withNonce = fn (mixed $attributes): array => ['nonce' => $this->nonce] + (array) $attributes;
        add_filter('wp_script_attributes', $withNonce);
        add_filter('wp_inline_script_attributes', $withNonce);
        $here = static fn (mixed $src): mixed => is_string($src) ? self::onThisOrigin($src, sanitize_text_field(wp_unslash($_SERVER['HTTP_HOST'] ?? ''))) : $src;
        add_filter('style_loader_src', $here, 100);
        add_filter('script_loader_src', $here, 100);

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built and escaped by the plugin.
        echo '<!DOCTYPE html>', "\n<html ", get_language_attributes(), $themeAttribute, ">\n<head>\n";
        echo '<meta charset="', esc_attr((string) get_option('blog_charset', 'UTF-8')), '">', "\n";
        echo '<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">', "\n";
        echo '<meta name="robots" content="noindex,nofollow">', "\n";
        echo '<title>', esc_html($title), "</title>\n";
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built and escaped by the plugin.
        echo BrandIcons::favicon(\MinPin\PLUGIN_FILE);
        wp_styles()->do_items($styles);
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built and escaped by the plugin.
        echo "</head>\n<body class=\"minpin-standalone\">\n", $body, "\n";
        if ($media) {
            wp_print_media_templates();
        }
        if ($scripts !== []) {
            wp_scripts()->do_items($scripts);
        }
        echo "</body>\n</html>";
    }

    /**
     * A file of this same host without scheme, host and port: WordPress builds addresses from its
     * settings, and the page may be open at another port or scheme, where the policy below and the
     * browser refuse them. Files of other hosts stay as they are.
     */
    public static function onThisOrigin(string $src, string $requestHost): string
    {
        $host = strtolower((string) preg_replace('/:\d+$/', '', $requestHost));
        if ($host === '' || preg_match('~^(?:https?:)?//([^/?#:]+)(?::\d+)?(/(?!/)[^\s]*)$~i', $src, $found) !== 1 || strtolower($found[1]) !== $host) {
            return $src;
        }

        return $found[2];
    }

    /** An inline script of the page itself; any other is refused by the policy below. */
    public function script(string $code): string
    {
        return '<script nonce="' . esc_attr($this->nonce) . '">' . $code . '</script>';
    }

    /** @return array<string, string> */
    public function headers(bool $media): array
    {
        // The templates of the Media Library are compiled with new Function().
        $eval = $media ? " 'unsafe-eval'" : '';

        return [
            'Cache-Control'           => 'no-store, no-cache, must-revalidate, max-age=0, private',
            'X-Robots-Tag'            => 'noindex, nofollow',
            'X-Frame-Options'         => 'SAMEORIGIN',
            'X-Content-Type-Options'  => 'nosniff',
            // Not "no-referrer": browsers would then send forms with "Origin: null".
            'Referrer-Policy'         => 'same-origin',
            // Pictures and styles may come from the CDN of the site; scripts only by the nonce.
            'Content-Security-Policy' => "default-src 'self'; script-src 'self' 'nonce-{$this->nonce}'{$eval}; "
                . "style-src 'self' 'unsafe-inline' https:; img-src 'self' data: blob: https: http:; font-src 'self' data: https:; "
                . "media-src 'self' blob: https:; connect-src 'self'; frame-src 'self'; frame-ancestors 'self'; "
                . "form-action 'self'; base-uri 'none'; object-src 'none'",
        ];
    }
}
