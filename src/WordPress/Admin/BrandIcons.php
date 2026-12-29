<?php
// src/WordPress/Admin/BrandIcons.php
declare(strict_types=1);

namespace MinPin\WordPress\Admin;

use MinPin\WordPress\Brand\Brand;

/**
 * The mascot, or the sign of another brand, outside the SPA: the WordPress admin
 * menu icon and the browser tab icon. Also opens the page to the full phone screen
 * (`viewport-fit=cover`), so the app's own safe-area paddings have an effect.
 *
 * Tab icon and viewport are gated by ThemeAttribute::isMinPinScreen(): the
 * public site and every other admin page keep their own.
 */
final class BrandIcons
{
    private const DIR = 'assets/images/mascot/';
    private const FALLBACK_MENU_ICON = 'dashicons-calendar-alt';

    public function __construct(private readonly string $pluginFile) {}

    public function register(): void
    {
        // Before core's own wp_site_icon() (priority 10) prints the site icon.
        \add_action('admin_head', [$this, 'printFavicon'], 1);
        \add_filter('admin_viewport_meta', [$this, 'filterViewport'], 10, 1);
    }

    /**
     * The one-colour mascot as a base64 data URI. Only this form is repainted
     * by WordPress (wp-admin/js/svg-painter.js) in the icon colours of the
     * current admin colour scheme: normal, hovered and current. The painter
     * rewrites every fill="…" in the file, so the file may hold no fill that
     * must keep its value (a <mask> would).
     */
    public static function menuIcon(string $pluginFile): string
    {
        $brand = Brand::current();
        if (!$brand->hasMascot()) {
            return $brand->menuSign();
        }

        $file = \dirname($pluginFile) . '/' . self::DIR . 'menu.svg';
        $svg = \is_readable($file) ? \file_get_contents($file) : false;

        return \is_string($svg) && $svg !== ''
            ? 'data:image/svg+xml;base64,' . \base64_encode($svg)
            : self::FALLBACK_MENU_ICON;
    }

    public function printFavicon(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification -- Reads which screen this is, changes nothing.
        if (!ThemeAttribute::isMinPinScreen($_GET)) {
            return;
        }

        \remove_action('admin_head', 'wp_site_icon');
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where it is built.
        echo self::favicon($this->pluginFile);
    }

    public static function favicon(string $pluginFile): string
    {
        $brand = Brand::current();

        return $brand->hasMascot()
            ? '<link rel="icon" type="image/svg+xml" sizes="any" href="'
                . \esc_url(\plugins_url(self::DIR . 'icon-small.svg', $pluginFile)) . '">' . "\n"
            : '<link rel="icon" href="' . \esc_url($brand->icon ?: $brand->sign(), ['http', 'https', 'data']) . '">' . "\n";
    }

    public function filterViewport(string $viewport): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification -- Reads which screen this is, changes nothing.
        if (!ThemeAttribute::isMinPinScreen($_GET) || \str_contains($viewport, 'viewport-fit')) {
            return $viewport;
        }

        return $viewport . ',viewport-fit=cover';
    }
}
