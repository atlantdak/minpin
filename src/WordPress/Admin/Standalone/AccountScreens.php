<?php

declare(strict_types=1);

namespace MinPin\WordPress\Admin\Standalone;

use MinPin\Core\Security\RateLimiter;
use MinPin\WordPress\Admin\AssetEnqueuer;
use MinPin\WordPress\Brand\Brand;
use Closure;
use WP_Error;
use WP_User;

/**
 * Sign in, sign out and a new password at the address of the app. Passwords, cookies and reset keys
 * are checked and made by WordPress, with the same hooks and field names as wp-login.php, so that
 * plugins that protect it work here too.
 */
final class AccountScreens
{
    public const MIN_PASSWORD = 12;

    private const NONCE = 'minpin_account';
    private const WINDOW = 15 * MINUTE_IN_SECONDS;
    /** Attempts in WINDOW from one address; an office shares one. */
    private const PER_ADDRESS = 30;
    /** Attempts in WINDOW from one address with one login. */
    private const PER_LOGIN = 10;
    /** Reset emails an hour to one login, whoever asks. */
    private const RESET_EMAILS = 3;

    /** One answer for all of these: which part was wrong is nobody's business. */
    private const WRONG_CREDENTIALS = ['invalid_username', 'invalid_email', 'incorrect_password', 'invalidcombo', 'empty_username', 'empty_password', 'authentication_failed'];

    /** @param Closure(): string $clientIp */
    public function __construct(
        private readonly RateLimiter $rateLimiter,
        private readonly Closure $clientIp,
    ) {
    }

    /**
     * @param array<array-key, mixed> $query
     * @return bool false: the user is signed in and asks for the app
     */
    public function show(string $screen, WP_User $user, array $query): bool
    {
        $isPost = sanitize_key(wp_unslash($_SERVER['REQUEST_METHOD'] ?? '')) === 'post';

        if ($screen === 'reset') {
            $this->reset($query, $isPost);
        } elseif ($screen === 'lost') {
            $this->lost($user, $isPost);
        } elseif (!$user->exists()) {
            $this->login($screen, $query, $isPost);
        } elseif ($screen === 'logout') {
            $this->logout($query);
        } elseif (!WordPressAccess::mayOpenApp($user)) {
            $this->noAccess($user);
        } elseif ($screen === 'login') {
            $this->leaveFor(AppAddress::url(self::appQuery($query['redirect_to'] ?? null)));
        } else {
            return false;
        }

        return true;
    }

    public static function logoutUrl(): string
    {
        return AppAddress::url([AppAddress::SCREEN => 'logout', '_wpnonce' => wp_create_nonce('log-out')]);
    }

    /**
     * Where to go after signing in, as parameters of the app. Only the query of an address is taken
     * from it, so that it can't lead anywhere else.
     *
     * @return array<string, string>
     */
    public static function appQuery(mixed $address): array
    {
        if (!is_string($address)) {
            return [];
        }
        parse_str((string) wp_parse_url($address, PHP_URL_QUERY), $query);
        unset($query[AppAddress::SCREEN], $query['page'], $query['_wpnonce']);

        return array_filter($query, 'is_string');
    }

    /** @param array<array-key, mixed> $query */
    private function login(string $screen, array $query, bool $isPost): void
    {
        $notice = null;
        $status = 200;
        $login  = '';
        $other  = false;
        // A deep link shows this screen in place of the app, so its own query is the way back.
        $target = $screen === 'login' ? self::appQuery($query['redirect_to'] ?? null) : self::appQuery('?' . http_build_query($query));

        if ($isPost) {
            $target = self::appQuery(self::posted('redirect_to'));
            $login  = trim(self::posted('log'));
            $error  = $this->refusal(['login:ip' => self::PER_ADDRESS, 'login:ip:' . strtolower($login) => self::PER_LOGIN]);
            if ($error === null) {
                // Reads log, pwd and rememberme from the form itself.
                $user = wp_signon();
                if ($user instanceof WP_User) {
                    $this->leaveFor(AppAddress::url($target));
                }
                $error = $this->signInError($user);
                $other = array_diff($user->get_error_codes(), self::WRONG_CREDENTIALS) !== [];
            }
            [$status, $notice] = $error;
        } elseif (($query['notice'] ?? '') === 'password') {
            $notice = ['success', __('Your new password is saved. Sign in with it.', 'minpin')];
        } elseif (($query['notice'] ?? '') === 'signed-out') {
            $notice = ['success', __('You are signed out.', 'minpin')];
        }

        $back = AppAddress::url($target);
        $this->render($status, [
            'title'  => __('Sign in', 'minpin'),
            'notice' => $notice,
            'action' => AppAddress::url([AppAddress::SCREEN => 'login']),
            'fields' => [
                ['name' => 'log', 'label' => __('Username or email', 'minpin'), 'type' => 'text', 'value' => $login, 'autocomplete' => 'username'],
                ['name' => 'pwd', 'label' => __('Password', 'minpin'), 'type' => 'password', 'autocomplete' => 'current-password'],
            ],
            'remember' => true,
            // A plugin of two-factor sign-in takes over after the password and reads this field too.
            'hidden' => ['redirect_to' => $back],
            'submit' => __('Sign in', 'minpin'),
            'links'  => array_filter([
                [AppAddress::url([AppAddress::SCREEN => 'lost']), __('Forgot your password?', 'minpin')],
                // Such a plugin may need fields that only the form of WordPress has.
                $other ? [wp_login_url($back), __('Sign in on the WordPress page', 'minpin')] : null,
            ]),
        ]);
    }

    private function lost(WP_User $user, bool $isPost): void
    {
        $notice = null;
        $status = 200;
        if ($isPost) {
            $login = strtolower(trim(self::posted('user_login')));
            $error = $this->refusal(['lost:ip' => self::PER_LOGIN]);
            if ($error !== null) {
                [$status, $notice] = $error;
            } else {
                if ($login !== '' && $this->rateLimiter->check('account:lost:' . $login, self::RESET_EMAILS, HOUR_IN_SECONDS)->allowed) {
                    add_filter('retrieve_password_message', static fn (mixed $message): mixed => is_string($message) ? WpAdminGate::withOwnLink($message) : $message, 101);
                    // Its answer tells whether there is such an account, so it is not shown.
                    retrieve_password();
                }
                $this->render(200, [
                    'title'  => __('Check your email', 'minpin'),
                    'intro'  => __('If there is an account with this username or email, we have sent it a link to choose a new password. It may take a few minutes; look in the spam folder too.', 'minpin'),
                    'links'  => [[AppAddress::url(), __('Back to sign in', 'minpin')]],
                ]);

                return;
            }
        }

        $this->render($status, [
            'title'  => __('New password', 'minpin'),
            'intro'  => __('We will send you a link to choose a new password.', 'minpin'),
            'notice' => $notice,
            'action' => AppAddress::url([AppAddress::SCREEN => 'lost']),
            'fields' => [
                ['name' => 'user_login', 'label' => __('Username or email', 'minpin'), 'type' => 'text', 'value' => $user->exists() ? $user->user_login : '', 'autocomplete' => 'username'],
            ],
            'submit' => __('Send the link', 'minpin'),
            'links'  => [[AppAddress::url(), $user->exists() ? sprintf(/* translators: %s: name of the product. */ __('Back to %s', 'minpin'), Brand::name()) : __('Back to sign in', 'minpin')]],
        ]);
    }

    /**
     * The same steps as wp-login.php?action=rp: the key moves from the address to a cookie, so that
     * it stays out of the browser history and of the Referer header.
     *
     * @param array<array-key, mixed> $query
     */
    private function reset(array $query, bool $isPost): void
    {
        $cookie = 'minpin-resetpass-' . COOKIEHASH;
        $here   = AppAddress::url([AppAddress::SCREEN => 'reset']);
        if (is_string($query['key'] ?? null) && is_string($query['login'] ?? null)) {
            self::setCookie($cookie, $query['login'] . ':' . $query['key']);
            $this->leaveFor($here);
        }

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- A name and a key as typed: check_password_reset_key() compares them, nothing prints them.
        $saved = is_string($_COOKIE[$cookie] ?? null) ? wp_unslash($_COOKIE[$cookie]) : '';
        $colon = strrpos($saved, ':');
        $login = $colon === false ? '' : substr($saved, 0, $colon);
        $key   = $colon === false ? '' : substr($saved, $colon + 1);
        $user  = $key === '' ? new WP_Error() : check_password_reset_key($key, $login);
        if (!$user instanceof WP_User || ($isPost && !hash_equals($key, self::posted('rp_key')))) {
            self::setCookie($cookie, '');
            $this->render(400, [
                'title' => __('This link no longer works', 'minpin'),
                'intro' => __('A link to choose a password works once and for one day. Ask for a new one.', 'minpin'),
                'links' => [[AppAddress::url([AppAddress::SCREEN => 'lost']), __('Send a new link', 'minpin')]],
            ]);

            return;
        }

        $notice = null;
        if ($isPost) {
            // With the slashes WordPress adds to $_POST: wp_signon() compares it that way too.
            // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- A password is never changed; the key of the letter was checked above.
            $password = trim(is_string($_POST['pass1'] ?? null) ? $_POST['pass1'] : '');
            $errors   = new WP_Error();
            if (mb_strlen(wp_unslash($password)) < self::MIN_PASSWORD) {
                /* translators: %d: how many characters. */
                $errors->add('minpin_short_password', sprintf(__('Use at least %d characters.', 'minpin'), self::MIN_PASSWORD));
            }
            // Plugins with rules for passwords read pass1 and pass2 here.
            $_POST['pass2'] = $_POST['pass1'] = $password;
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The hook of WordPress itself.
            do_action('validate_password_reset', $errors, $user);
            if (!$errors->has_errors()) {
                reset_password($user, $password);
                self::setCookie($cookie, '');
                $this->leaveFor(AppAddress::url([AppAddress::SCREEN => 'login', 'notice' => 'password']));
            }
            $notice = ['error', wp_strip_all_tags(implode(' ', $errors->get_error_messages()))];
        }

        $this->render($notice === null ? 200 : 400, [
            'title'  => __('Choose a new password', 'minpin'),
            'notice' => $notice,
            'action' => $here,
            'fields' => [
                // Read by password managers, so that they save the password for the right account.
                ['name' => 'log', 'label' => __('Username', 'minpin'), 'type' => 'text', 'value' => $user->user_login, 'autocomplete' => 'username', 'readonly' => true],
                [
                    'name' => 'pass1', 'label' => __('New password', 'minpin'), 'type' => 'password', 'autocomplete' => 'new-password',
                    /* translators: %d: how many characters. */
                    'help' => sprintf(__('At least %d characters. A few unrelated words are easy to remember and hard to guess.', 'minpin'), self::MIN_PASSWORD),
                ],
            ],
            'hidden' => ['rp_key' => $key],
            'submit' => __('Save the password', 'minpin'),
        ]);
    }

    /** @param array<array-key, mixed> $query */
    private function logout(array $query): void
    {
        if (wp_verify_nonce(is_string($query['_wpnonce'] ?? null) ? $query['_wpnonce'] : '', 'log-out')) {
            wp_logout();
            $this->leaveFor(AppAddress::url([AppAddress::SCREEN => 'login', 'notice' => 'signed-out']));
        }

        $this->render(200, [
            'title' => __('Do you want to sign out?', 'minpin'),
            'links' => [[AppAddress::url(), sprintf(/* translators: %s: name of the product. */ __('Back to %s', 'minpin'), Brand::name())]],
            'button' => [self::logoutUrl(), __('Sign out', 'minpin')],
        ]);
    }

    private function noAccess(WP_User $user): void
    {
        $this->render(403, [
            'title'  => __('No access', 'minpin'),
            /* translators: 1: name of the signed-in person, 2: name of the product. */
            'intro'  => sprintf(__('You are signed in as %1$s. This account can’t open %2$s. Ask an administrator of the site for a role, or sign in with another account.', 'minpin'), $user->display_name, Brand::name()),
            'links'  => [[home_url('/'), __('Go to the site', 'minpin')]],
            'button' => [self::logoutUrl(), __('Sign out', 'minpin')],
        ]);
    }

    /**
     * Why a sent form is not even looked at; null when it is.
     *
     * @param array<string, int> $limits
     * @return array{int, array{string, string}}|null
     */
    private function refusal(array $limits): ?array
    {
        if (!self::isOwnForm() || !wp_verify_nonce(self::posted('_wpnonce'), self::NONCE)) {
            return [403, ['error', __('This page was open for too long. Try again.', 'minpin')]];
        }
        $address = self::network(($this->clientIp)());
        foreach ($limits as $name => $limit) {
            $decision = $this->rateLimiter->check('account:' . $name . ':' . $address, $limit, self::WINDOW);
            if (!$decision->allowed) {
                header('Retry-After: ' . $decision->retryAfter);
                $minutes = (int) ceil($decision->retryAfter / MINUTE_IN_SECONDS);

                /* translators: %d: how many minutes. */
                return [429, ['error', sprintf(_n('Too many attempts. Try again in %d minute.', 'Too many attempts. Try again in %d minutes.', $minutes, 'minpin'), $minutes)]];
            }
        }

        return null;
    }

    /** @return array{int, array{string, string}} */
    private function signInError(WP_Error $error): array
    {
        foreach ($error->get_error_codes() as $code) {
            // The words of a plugin: a locked account, a code that is missing.
            if (!in_array($code, self::WRONG_CREDENTIALS, true)) {
                return [403, ['error', wp_strip_all_tags($error->get_error_message($code)) ?: __('You can’t sign in here.', 'minpin')]];
            }
        }

        return [401, ['error', __('Wrong username or password.', 'minpin')]];
    }

    /** The nonce is the same for every visitor, so a form of another site is told by what the browser says. */
    private static function isOwnForm(): bool
    {
        $site   = sanitize_text_field(wp_unslash($_SERVER['HTTP_SEC_FETCH_SITE'] ?? ''));
        $origin = sanitize_text_field(wp_unslash($_SERVER['HTTP_ORIGIN'] ?? ''));

        return $site !== 'cross-site' && ($origin === '' || wp_parse_url($origin, PHP_URL_HOST) === wp_parse_url(AppAddress::url(), PHP_URL_HOST));
    }

    /** One IPv6 subscriber has a whole /64 network. */
    private static function network(string $ip): string
    {
        $packed = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? inet_pton($ip) : false;

        return $packed === false ? $ip : bin2hex(substr($packed, 0, 8));
    }

    private static function posted(string $name): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- refusal() checks the nonce, reset() the key of the letter; passwords and names go to WordPress as typed.
        return is_string($_POST[$name] ?? null) ? wp_unslash($_POST[$name]) : '';
    }

    private static function setCookie(string $name, string $value): void
    {
        setcookie($name, $value, [
            'expires'  => $value === '' ? time() - YEAR_IN_SECONDS : 0,
            'path'     => COOKIEPATH ?: '/',
            'domain'   => (string) COOKIE_DOMAIN,
            'secure'   => is_ssl(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    private function leaveFor(string $url): never
    {
        wp_safe_redirect($url);
        exit;
    }

    /** @param array<string, mixed> $screen */
    private function render(int $status, array $screen): void
    {
        $page = new StandalonePage();
        ob_start();
        (static function (array $screen, string $nonce, StandalonePage $page): void {
            require dirname(__DIR__, 4) . '/templates/app/account.php';
        })($screen, wp_create_nonce(self::NONCE), $page);
        $body = (string) ob_get_clean();

        AssetEnqueuer::style();
        /* translators: 1: name of the screen, 2: name of the site. */
        $title = sprintf(__('%1$s ‹ %2$s', 'minpin'), $screen['title'], wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES));
        $page->send($status, $title, $body, [AssetEnqueuer::HANDLE]);
    }
}
