<?php
// src/WordPress/Admin/ThemeAttribute.php
declare(strict_types=1);

namespace MinPin\WordPress\Admin;

use MinPin\WordPress\Preferences\UserPreferencesRepository;
use MinPin\WordPress\Preferences\UserPreferencesSchema;

/**
 * Puts the user's theme choice on <html> BEFORE the page is painted.
 *
 * Why the `language_attributes` filter and not an inline script: wp-admin
 * prints `<html <?php language_attributes(); ?>>` at the very top of
 * admin-header.php, so this is the only hook that runs before the opening
 * <html> tag exists. Anything later (admin_head, the SPA bootstrap) paints a
 * light frame first and then repaints it dark — the flash we are avoiding.
 *
 * Three states, matching the CSS contract:
 *   auto  -> NO attribute, so `@media (prefers-color-scheme: dark)` decides;
 *   light -> data-theme="light", which also disables that media block;
 *   dark  -> data-theme="dark".
 *
 * Only MinPin screens are touched: the filter runs on every admin page, so an
 * unscoped attribute would leak our theme state onto the rest of wp-admin.
 */
final class ThemeAttribute
{
    public function __construct(private readonly UserPreferencesRepository $repo) {}

    public function register(): void
    {
        \add_filter('language_attributes', [$this, 'filterLanguageAttributes'], 10, 1);
    }

    public function filterLanguageAttributes(string $output): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification -- Reads which screen this is, changes nothing.
        if (!self::isMinPinScreen($_GET)) {
            return $output;
        }

        $userId = \function_exists('get_current_user_id') ? \get_current_user_id() : 0;
        if ($userId === 0) {
            return $output;
        }

        $prefs = $this->repo->get($userId);
        $theme = \is_string($prefs['theme'] ?? null) ? $prefs['theme'] : 'auto';

        return $output . self::attributeFor($theme);
    }

    /**
     * Pure: theme id -> the attribute chunk appended to the <html> tag.
     * 'auto' and anything unrecognised yield '' — an absent attribute is the
     * "auto" state, so an unknown value degrades to following the OS.
     */
    public static function attributeFor(string $theme): string
    {
        if ($theme === 'auto' || !\in_array($theme, UserPreferencesSchema::VALID_THEMES, true)) {
            return '';
        }

        return ' data-theme="' . \esc_attr($theme) . '"';
    }

    /**
     * Pure: is this request one of our admin screens? All MinPin submenus share
     * the parent slug, so `page=minpin` covers every module.
     *
     * @param array<string, mixed> $query
     */
    public static function isMinPinScreen(array $query): bool
    {
        return isset($query['page'])
            && \is_string($query['page'])
            && $query['page'] === MenuRegistrar::PARENT_SLUG;
    }
}
