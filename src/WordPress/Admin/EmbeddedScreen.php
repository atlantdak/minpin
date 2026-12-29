<?php
// src/WordPress/Admin/EmbeddedScreen.php
declare(strict_types=1);

namespace MinPin\WordPress\Admin;

/**
 * Fits the app into `wp-admin/admin.php?page=minpin` as a page of WordPress: the admin bar, the
 * admin menu and notices of WordPress and other plugins stay on screen. The whole window belongs
 * to the app only at its own address (Standalone\StandaloneHost).
 *
 * The app fills the page to its edges, so the inner margins of wp-admin go, and the footer with
 * them: it would lie on top of the app. Every selector is scoped to `body.minpin-embedded`.
 */
final class EmbeddedScreen
{
    public const BODY_CLASS = 'minpin-embedded';

    public function register(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification -- Reads which screen this is, changes nothing.
        \add_filter('admin_body_class', static fn (mixed $classes): string => self::bodyClassFor($_GET, (string) $classes));
        \add_action('admin_head', [$this, 'printCss']);
    }

    public function printCss(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification -- Reads which screen this is, changes nothing.
        if (!ThemeAttribute::isMinPinScreen($_GET)) {
            return;
        }

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Constant CSS.
        echo '<style id="minpin-embedded-css">' . self::css() . '</style>';
    }

    /** @param array<string, mixed> $query */
    public static function bodyClassFor(array $query, string $classes): string
    {
        return ThemeAttribute::isMinPinScreen($query) ? $classes . ' ' . self::BODY_CLASS : $classes;
    }

    public static function css(): string
    {
        return 'body.minpin-embedded #wpfooter {
    display: none;
}
body.minpin-embedded #wpcontent {
    padding-left: 0;
    padding-right: 0;
}
body.minpin-embedded #wpbody-content {
    padding-bottom: 0;
}
body.minpin-embedded #wpbody-content > :is(.notice, .updated, .error, .update-nag) {
    margin: 12px 20px;
}
/*
 * One scrollbar: the app scrolls inside itself and stays in place. The page is higher than the
 * window only when the menu of WordPress is, and then the wheel over the menu moves the menu.
 * Not when notices leave the app no room (useViewportHeight.ts): the page scrolls as any other.
 */
html:has(> body.minpin-embedded:not(.minpin-page-scrolls)) {
    scrollbar-width: none;
}
html:has(> body.minpin-embedded:not(.minpin-page-scrolls))::-webkit-scrollbar {
    display: none;
}
@media screen and (min-width: 783px) {
    body.minpin-embedded:not(.minpin-page-scrolls) #wpbody-content {
        position: sticky;
        top: var(--wp-admin--admin-bar--height, 32px);
    }
}
body.minpin-embedded:not(.minpin-page-scrolls) .app-main__scroll {
    overscroll-behavior: contain;
}
/* WordPress gives it the class "inline", which is also a utility class in the styles of the app. */
body.minpin-embedded #wpbody-content > .update-nag {
    display: block;
}';
    }
}
