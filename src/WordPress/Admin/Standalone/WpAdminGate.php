<?php

declare(strict_types=1);

namespace MinPin\WordPress\Admin\Standalone;

/** Keeps MinPin staff and customers out of wp-admin and leads them to the app or their account page. */
final class WpAdminGate
{
    public function register(): void
    {
        // Before wp-admin/menu.php refuses a page with an error, and after the roles are repaired (20).
        add_action('init', $this->guard(...), 22);
        add_filter('show_admin_bar', static fn (mixed $show): mixed => WordPressAccess::isKeptOut(wp_get_current_user()) ? false : $show, 100);
        add_filter('login_redirect', $this->afterLogin(...), 100, 3);
        // The only screen that lists and revokes them is the WordPress profile.
        add_filter('wp_is_application_passwords_available_for_user', static fn (mixed $available, mixed $user): mixed => $user instanceof \WP_User && WordPressAccess::isKeptOut($user) ? false : $available, 10, 2);
        add_filter('retrieve_password_message', $this->resetMessage(...), 100, 4);
        add_filter('wp_new_user_notification_email', $this->newUserEmail(...), 100, 2);
    }

    private function guard(): void
    {
        $user = wp_get_current_user();
        // Visitors and other plugins send their forms to these two, whoever is signed in.
        if (!is_admin() || wp_doing_ajax() || ($GLOBALS['pagenow'] ?? '') === 'admin-post.php' || !WordPressAccess::isKeptOut($user)) {
            return;
        }

        nocache_headers();
        // phpcs:ignore WordPress.Security.NonceVerification -- Reads which screen this is, changes nothing.
        wp_safe_redirect(WordPressAccess::insteadOfAdmin($user, wp_unslash($_GET)));
        exit;
    }

    /** Spares the visit to wp-admin that guard() would answer with the same redirect. */
    private function afterLogin(mixed $to, mixed $requested, mixed $user): mixed
    {
        if (!$user instanceof \WP_User || !WordPressAccess::isKeptOut($user)) {
            return $to;
        }
        $to = (string) $to;
        if ($to !== '' && !str_starts_with(set_url_scheme($to, 'http'), set_url_scheme(admin_url(), 'http')) && !str_starts_with($to, 'wp-admin')) {
            return $to;
        }
        parse_str((string) wp_parse_url($to, PHP_URL_QUERY), $query);

        return WordPressAccess::insteadOfAdmin($user, $query);
    }

    private function resetMessage(mixed $message, mixed $key, mixed $login, mixed $user): mixed
    {
        return is_string($message) && $user instanceof \WP_User && $this->signsInHere($user) ? self::withOwnLink($message) : $message;
    }

    private function newUserEmail(mixed $email, mixed $user): mixed
    {
        if (is_array($email) && is_string($email['message'] ?? null) && $user instanceof \WP_User && $this->signsInHere($user)) {
            $email['message'] = self::withOwnLink($email['message']);
        }

        return $email;
    }

    private function signsInHere(\WP_User $user): bool
    {
        return WordPressAccess::isKeptOut($user) && WordPressAccess::mayOpenApp($user);
    }

    /** The "choose a password" link of WordPress, with the same key, on our own screen. */
    public static function withOwnLink(string $message): string
    {
        return (string) preg_replace_callback('~https?://[^\s<>"]+~', static function (array $found): string {
            parse_str(html_entity_decode((string) wp_parse_url($found[0], PHP_URL_QUERY)), $query);
            if (!in_array($query['action'] ?? '', ['rp', 'resetpass'], true) || !is_string($query['key'] ?? null) || !is_string($query['login'] ?? null)) {
                return $found[0];
            }

            return AppAddress::url([AppAddress::SCREEN => 'reset', 'key' => $query['key'], 'login' => $query['login']]);
        }, $message);
    }
}
