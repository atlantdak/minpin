<?php

declare(strict_types=1);

namespace MinPin\WordPress\Accounts;

use WP_Error;

/** Creates and changes WordPress accounts. No rights are checked here: the callers do that. */
class SiteAccounts
{
    /** User meta of WordPress itself: an address waiting for its owner to confirm it. */
    private const NEW_EMAIL = '_new_email';
    private const TWO_DAYS = 172800;

    public function isNetwork(): bool
    {
        return is_multisite();
    }

    /** Anybody on this WordPress, also on another site of the network. */
    public function idOf(string $email): ?int
    {
        return email_exists($email) ?: (username_exists($email) ?: null);
    }

    /** With a password nobody knows. On a network the account belongs to no site until its owner accepts the invitation. */
    public function create(string $email, string $name, string $role): int|WP_Error
    {
        // The nicename is public (author pages), so it is not made from the email.
        $nicename = 'team-' . strtolower(wp_generate_password(12, false));
        $login    = strlen($email) <= 60 && validate_username($email) ? $email : $nicename;
        $password = wp_generate_password(32, true, true);
        $names    = ['user_nicename' => $nicename, 'nickname' => $name, 'display_name' => $name];

        if (!is_multisite()) {
            return wp_insert_user(wp_slash(['user_login' => $login, 'user_email' => $email, 'user_pass' => $password, 'role' => $role] + $names));
        }

        $id = wpmu_create_user($login, $password, $email);

        return $id === false ? new WP_Error('create_failed') : wp_update_user(wp_slash(['ID' => $id] + $names));
    }

    /** An invitation in the form WordPress keeps for its own "Add Existing User". Returns its key. */
    public function inviteToSite(int $userId, string $email, string $role): string
    {
        $key = wp_generate_password(20, false);
        add_option('new_user_' . $key, ['user_id' => $userId, 'email' => $email, 'role' => $role], '', false);

        return $key;
    }

    /** WordPress tells the previous address about a new one. */
    public function save(int $userId, ?string $name, ?string $email): ?WP_Error
    {
        $fields = ($name === null ? [] : ['display_name' => $name, 'nickname' => $name]) + ($email === null ? [] : ['user_email' => $email]);
        $result = wp_update_user(wp_slash(['ID' => $userId] + $fields));
        if (is_wp_error($result)) {
            return $result;
        }
        if ($email !== null) {
            $this->forgetNewEmail($userId);
        }

        return null;
    }

    public function endSessions(int $userId): void
    {
        \WP_Session_Tokens::get_instance($userId)->destroy_all();
    }

    // ── The signed-in user ───────────────────────────────────────────────────

    public function loginOf(int $userId): string
    {
        return (string) (get_userdata($userId)->user_login ?? '');
    }

    public function endOtherSessions(): void
    {
        wp_destroy_other_sessions();
    }

    public function otherSessions(int $userId): int
    {
        return max(0, count(\WP_Session_Tokens::get_instance($userId)->get_all()) - (wp_get_session_token() === '' ? 0 : 1));
    }

    public function isPassword(int $userId, string $password): bool
    {
        $user = get_userdata($userId);

        // WordPress keeps passwords as its forms send them, with slashes.
        return $user !== false && wp_check_password(wp_slash($password), $user->user_pass, $userId);
    }

    /** Every other session ends. This one goes on, so the page that is open keeps working. */
    public function changeOwnPassword(int $userId, string $password): ?WP_Error
    {
        $token   = wp_get_session_token();
        $session = $token === '' ? null : \WP_Session_Tokens::get_instance($userId)->get($token);
        $result  = wp_update_user(['ID' => $userId, 'user_pass' => wp_slash($password)]);
        if (is_wp_error($result)) {
            return $result;
        }
        if ($session === null) {
            $this->endSessions($userId);

            return null;
        }
        // wp_update_user() has started a new session; the nonces of the page belong to the old one.
        wp_set_auth_cookie($userId, (int) $session['expiration'] - (int) ($session['login'] ?? 0) > self::TWO_DAYS, '', $token);
        wp_destroy_other_sessions();

        return null;
    }

    /** @return array{hash: string, newemail: string}|null */
    public function newEmail(int $userId): ?array
    {
        $saved = get_user_meta($userId, self::NEW_EMAIL, true);

        return is_array($saved) && isset($saved['hash'], $saved['newemail']) ? $saved : null;
    }

    /** Returns the key to confirm the address with. */
    public function rememberNewEmail(int $userId, string $email): string
    {
        $key = wp_generate_password(32, false);
        update_user_meta($userId, self::NEW_EMAIL, ['hash' => $key, 'newemail' => $email]);

        return $key;
    }

    public function forgetNewEmail(int $userId): void
    {
        delete_user_meta($userId, self::NEW_EMAIL);
    }
}
