<?php

declare(strict_types=1);

namespace MinPin\WordPress\Admin\Standalone;

/**
 * The address of the app on the site itself: https://site/minpin/, or https://site/?page=minpin when
 * the site has no permalinks or a page of its own at that address.
 *
 * Needs no rewrite rule: the path is read from the request.
 */
final class AppAddress
{
    public const SLUG_OPTION = 'minpin_app_slug';
    /** Earlier slugs: links in emails already sent keep working. */
    public const OLD_SLUGS_OPTION = 'minpin_app_old_slugs';
    public const DEFAULT_SLUG = 'minpin';
    /** Emergency switch in wp-config.php: true gives everybody wp-admin back and closes this address. */
    public const OFF_CONSTANT = 'MINPIN_DISABLE_OWN_ADDRESS';
    /** Names a page of the app that is not the app itself: login, lost, reset, logout. */
    public const SCREEN = 'screen';

    private const PAGE = 'minpin';
    private const KEPT_OLD_SLUGS = 10;
    private const SLUG_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    public static function register(): void
    {
        add_filter('wp_unique_post_slug_is_bad_hierarchical_slug', static fn (mixed $bad, mixed $slug, mixed $type = '', mixed $parent = 0): mixed => (int) $parent === 0 && self::isReservedFor((string) $slug) ? true : $bad, 10, 4);
        add_filter('wp_unique_post_slug_is_bad_flat_slug', static fn (mixed $bad, mixed $slug): mixed => self::isReservedFor((string) $slug) ? true : $bad, 10, 2);
        add_action('add_option_' . self::SLUG_OPTION, static fn (mixed $name, mixed $slug) => self::remember(self::DEFAULT_SLUG, (string) $slug), 10, 2);
        add_action('update_option_' . self::SLUG_OPTION, static fn (mixed $old, mixed $slug) => self::remember((string) $old, (string) $slug), 10, 2);
    }

    public static function isEnabled(): bool
    {
        return !(defined(self::OFF_CONSTANT) && constant(self::OFF_CONSTANT));
    }

    public static function slug(): string
    {
        $slug = get_option(self::SLUG_OPTION, self::DEFAULT_SLUG);

        return is_string($slug) && preg_match(self::SLUG_PATTERN, $slug) === 1 ? $slug : self::DEFAULT_SLUG;
    }

    /** @param array<array-key, mixed> $params */
    public static function url(array $params = []): string
    {
        unset($params['page']);
        if (self::hasPath()) {
            $base = self::home() . self::prefix() . '/' . self::slug() . '/';
        } else {
            $base   = self::home() . '/';
            $params = ['page' => self::PAGE] + $params;
        }

        return $params === [] ? $base : $base . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Whether a request is for the app: 'here', 'moved' (an address that now leads to url()) or
     * null for the rest of the site.
     *
     * @param array<array-key, mixed> $query
     * @return 'here'|'moved'|null
     */
    public static function match(string $requestUri, array $query): ?string
    {
        if (!self::isEnabled()) {
            return null;
        }
        // Not wp_parse_url(): it takes the start of "//name" for a host.
        $path = rtrim(rawurldecode((string) strtok($requestUri, '?')), '/');
        $home = rtrim((string) wp_parse_url(self::home(), PHP_URL_PATH), '/');

        if (($query['page'] ?? null) === self::PAGE && ($path === $home || $path === $home . '/index.php')) {
            return self::hasPath() ? 'moved' : 'here';
        }
        if (!self::hasPermalinks()) {
            return null;
        }

        $root = $home . self::prefix() . '/';
        if ($path === $root . self::slug()) {
            return self::hasPath() ? 'here' : null;
        }
        foreach (self::oldSlugs() as $slug) {
            if ($path === $root . $slug) {
                return self::isTaken($slug) ? null : 'moved';
            }
        }

        return null;
    }

    /** Why the administrator can't choose this slug; null when they can. */
    public static function problemWith(string $slug): ?string
    {
        if (preg_match(self::SLUG_PATTERN, $slug) !== 1) {
            return __('Use small Latin letters, numbers and hyphens, for example: booking-desk', 'minpin');
        }
        if (in_array($slug, self::usedByWordPress(), true) || file_exists(ABSPATH . $slug)) {
            return __('WordPress uses this address itself. Choose another one.', 'minpin');
        }
        if (self::isTaken($slug)) {
            return __('The site already has a page at this address. Choose another one.', 'minpin');
        }

        return null;
    }

    /** False: the app answers at ?page=minpin. */
    public static function hasPath(): bool
    {
        return self::hasPermalinks() && !self::isTaken(self::slug());
    }

    private static function hasPermalinks(): bool
    {
        return (string) get_option('permalink_structure', '') !== '';
    }

    /** The address in the settings, without home_url(): plugins of languages add a language to it. */
    private static function home(): string
    {
        $home = rtrim((string) get_option('home', ''), '/');

        return is_ssl() || force_ssl_admin() ? (string) set_url_scheme($home, 'https') : $home;
    }

    /** Sites without mod_rewrite have permalinks like /index.php/name/. */
    private static function prefix(): string
    {
        return str_starts_with((string) get_option('permalink_structure', ''), '/index.php') ? '/index.php' : '';
    }

    /** Published only: the slug of a draft is not checked by WordPress, and any author can write one. */
    private static function isTaken(string $slug): bool
    {
        $types = trim((string) get_option('permalink_structure', ''), '/') === '%postname%' ? ['page', 'post'] : ['page'];
        $post  = get_page_by_path($slug, OBJECT, $types);

        return $post instanceof \WP_Post && in_array($post->post_status, ['publish', 'private'], true);
    }

    /** New pages can't take the address; one that had it before MinPin keeps it. */
    private static function isReservedFor(string $slug): bool
    {
        return self::isEnabled() && $slug === self::slug() && !self::isTaken($slug);
    }

    /** @return list<string> */
    private static function usedByWordPress(): array
    {
        global $wp_rewrite;
        $names = ['wp-admin', 'wp-login', 'wp-content', 'wp-includes', 'wp-json', 'index', 'xmlrpc', 'embed', 'robots', 'favicon', 'sitemap'];
        if ($wp_rewrite instanceof \WP_Rewrite) {
            array_push($names, ...$wp_rewrite->feeds, ...[
                $wp_rewrite->author_base, $wp_rewrite->search_base, $wp_rewrite->comments_base, $wp_rewrite->pagination_base, $wp_rewrite->feed_base,
                trim($wp_rewrite->front, '/'),
            ]);
        }
        foreach ([...get_post_types([], 'objects'), ...get_taxonomies([], 'objects')] as $type) {
            $names[] = is_array($type->rewrite) ? (string) ($type->rewrite['slug'] ?? '') : '';
            $names[] = is_string($type->has_archive ?? null) ? $type->has_archive : '';
        }

        return array_map(static fn (mixed $name): string => explode('/', trim((string) $name, '/'))[0], $names);
    }

    /** @return list<string> */
    private static function oldSlugs(): array
    {
        $slugs = get_option(self::OLD_SLUGS_OPTION, []);

        return is_array($slugs) ? array_values(array_filter($slugs, 'is_string')) : [];
    }

    private static function remember(string $old, string $new): void
    {
        $slugs = array_values(array_diff([$old, ...self::oldSlugs()], [$new, '']));
        update_option(self::OLD_SLUGS_OPTION, array_values(array_unique(array_slice($slugs, 0, self::KEPT_OLD_SLUGS))));
    }
}
