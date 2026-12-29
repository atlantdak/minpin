<?php
// src/WordPress/Admin/AssetEnqueuer.php
declare(strict_types=1);

namespace MinPin\WordPress\Admin;

use MinPin\WordPress\Brand\Brand;
use MinPin\WordPress\I18n\TextDomain;

final class AssetEnqueuer
{
    public const HANDLE = 'minpin-admin-spa';
    public const BOOT_TAG_ID = 'minpin-admin-boot';

    /**
     * @param array<string, mixed> $bootPayload
     * @param list<string>         $extraDeps
     * @return string The inline JSON tag HTML — caller must echo it in the page body
     *                so it appears BEFORE footer scripts execute.
     */
    public function enqueue(array $bootPayload, array $extraDeps = []): string
    {
        $baseDeps = ['wp-element', 'wp-components', 'wp-i18n'];
        $deps = array_values(array_unique(array_merge($baseDeps, $extraDeps)));

        $releaseVersion = \defined('\MinPin\VERSION') ? \MinPin\VERSION : '0.0.0';
        $isDev = self::isDevMode();
        $pluginDir = \defined('\MinPin\PLUGIN_FILE')
            ? \dirname(\MinPin\PLUGIN_FILE)
            : '';

        $jsVer = self::resolveAssetVersion(
            $pluginDir . '/assets/js/admin-spa/admin-spa.js',
            $releaseVersion,
            $isDev
        );

        \wp_enqueue_script(
            self::HANDLE,
            \plugins_url('assets/js/admin-spa/admin-spa.js', \MinPin\PLUGIN_FILE),
            $deps,
            $jsVer,
            true
        );
        TextDomain::forScript(self::HANDLE);

        self::style();

        // The payload repeats parts of the address, so "</script>" in it must not end the tag.
        $json = \wp_json_encode(
            $bootPayload,
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );

        return sprintf(
            '<script type="application/json" id="%s">%s</script>',
            esc_attr(self::BOOT_TAG_ID),
            $json
        );
    }

    /** The styles alone are enough for the sign-in screens. */
    public static function style(): void
    {
        \wp_enqueue_style(
            self::HANDLE,
            \plugins_url('assets/js/admin-spa/admin-spa.css', \MinPin\PLUGIN_FILE),
            ['wp-components'],
            self::resolveAssetVersion(
                (\defined('\MinPin\PLUGIN_FILE') ? \dirname(\MinPin\PLUGIN_FILE) : '') . '/assets/js/admin-spa/admin-spa.css',
                \defined('\MinPin\VERSION') ? \MinPin\VERSION : '0.0.0',
                self::isDevMode()
            )
        );
        $brandCss = Brand::current()->palette()->adminCss();
        if ($brandCss !== '') {
            \wp_add_inline_style(self::HANDLE, $brandCss);
        }
    }

    /**
     * Resolve the cache-busting version string for a built asset.
     *
     * In dev (WP_DEBUG / SCRIPT_DEBUG) we use the built file's mtime so a fresh
     * `npm run build:admin` is served immediately instead of a stale bundle —
     * the release VERSION string never changes between local rebuilds. In prod
     * we keep the stable release version for long-lived CDN/browser caching.
     * A missing built file degrades to the release version (never errors).
     *
     * @internal Exposed for unit testing; not part of the public contract.
     */
    public static function resolveAssetVersion(string $assetAbsolutePath, string $releaseVersion, bool $isDev): string
    {
        if ($isDev && \is_file($assetAbsolutePath)) {
            $mtime = @\filemtime($assetAbsolutePath);
            if ($mtime !== false) {
                return (string) $mtime;
            }
        }

        return $releaseVersion;
    }

    private static function isDevMode(): bool
    {
        return (\defined('WP_DEBUG') && \WP_DEBUG)
            || (\defined('SCRIPT_DEBUG') && \SCRIPT_DEBUG);
    }
}
