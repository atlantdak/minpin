<?php

declare(strict_types=1);

namespace MinPin\WordPress\Admin\Standalone;

use MinPin\WordPress\Admin\AdminPageController;
use MinPin\WordPress\Admin\AssetEnqueuer;
use MinPin\WordPress\Admin\ThemeAttribute;
use MinPin\WordPress\Brand\Brand;
use MinPin\WordPress\Preferences\UserPreferencesRepository;
use Closure;

/** Serves the app and its sign-in screens at AppAddress, instead of a page of the theme. */
final class StandaloneHost
{
    public const MODE = 'standalone';

    /** @var 'here'|'moved'|null|false false: not known yet */
    private string|null|false $match = false;

    /** @param Closure(): AdminPageController $app built only when the app is shown */
    public function __construct(
        private readonly Closure $app,
        private readonly AccountScreens $screens,
        private readonly UserPreferencesRepository $preferences,
    ) {
    }

    public function register(): void
    {
        // Like wp-admin: in the language of the user. From here, as names are translated on init.
        add_filter('determine_locale', fn (mixed $locale): mixed => function_exists('wp_get_current_user') && $this->match() !== null ? get_user_locale() : $locale);
        // Before the theme and the main query; plugins have set themselves up by then.
        add_action('wp_loaded', $this->handle(...), 99);
    }

    private function handle(): void
    {
        $match = $this->match();
        if ($match === null) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification -- Reads which screen this is, changes nothing.
        $query = wp_unslash($_GET);
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- The name cache plugins read.
        defined('DONOTCACHEPAGE') || define('DONOTCACHEPAGE', true);
        nocache_headers();
        // As wp-login.php does: a password never goes over http when the site forbids it.
        if ($match === 'moved' || (force_ssl_admin() && !is_ssl())) {
            wp_safe_redirect(AppAddress::url($query));
            exit;
        }

        $screen = $query[AppAddress::SCREEN] ?? '';
        $user   = wp_get_current_user();
        if (!$this->screens->show(is_string($screen) ? $screen : '', $user, $query)) {
            $this->showApp();
        }
        exit;
    }

    private function showApp(): void
    {
        ob_start();
        ($this->app)()->renderPage();
        $body = (string) ob_get_clean();

        $media   = did_action('wp_enqueue_media') > 0;
        $theme   = $this->preferences->get(get_current_user_id())['theme'] ?? 'auto';
        $styles  = $scripts = [AssetEnqueuer::HANDLE];
        if ($media) {
            $styles  = ['media-views', ...$styles];
            $scripts = ['media-editor', 'media-audiovideo', ...$scripts];
            // wp-admin prints it on every page of its own.
            wp_add_inline_script('media-editor', 'var ajaxurl = ' . wp_json_encode(admin_url('admin-ajax.php', 'relative')) . ';', 'before');
        }

        (new StandalonePage())->send(
            200,
            // "‹" is where the app puts the name of the screen (documentTitle.ts).
            Brand::name() . ' ‹ ' . wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES),
            $body,
            $styles,
            $scripts,
            ThemeAttribute::attributeFor(is_string($theme) ? $theme : 'auto'),
            $media,
        );
    }

    /** @return 'here'|'moved'|null */
    private function match(): ?string
    {
        if ($this->match === false) {
            // get_option() and the like ask for the locale themselves.
            $this->match = null;
            // phpcs:ignore WordPress.Security.NonceVerification -- Reads which screen this is, changes nothing.
            $this->match = AppAddress::match(esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'] ?? '')), $_GET);
        }

        return $this->match;
    }
}
