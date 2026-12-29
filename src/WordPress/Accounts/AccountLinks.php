<?php

declare(strict_types=1);

namespace MinPin\WordPress\Accounts;

use MinPin\WordPress\Admin\AdminAppUrl;
use MinPin\WordPress\Admin\Standalone\AppAddress;
use MinPin\WordPress\Admin\Standalone\WordPressAccess;

/** Addresses sent to the owner of an account. */
class AccountLinks
{
    /** Where the person chooses a password, once and for a day. Null when this site forbids it. */
    public function password(int $userId): ?string
    {
        $user = get_userdata($userId);
        $key  = $user === false ? '' : get_password_reset_key($user);
        if (!is_string($key) || $key === '') {
            return null;
        }

        if (WordPressAccess::isKeptOut($user) && WordPressAccess::mayOpenApp($user)) {
            return AppAddress::url([AppAddress::SCREEN => 'reset', 'key' => $key, 'login' => $user->user_login]);
        }

        return network_site_url('wp-login.php?action=rp&key=' . $key . '&login=' . rawurlencode($user->user_login), 'login');
    }

    /** Opened by the signed-in owner of the account: the panel then confirms the new address. */
    public function confirmEmail(string $key): string
    {
        return AdminAppUrl::module('profile', ['confirm_email' => $key]);
    }

    /** Accepts an invitation to a site of a network: the address WordPress itself answers. */
    public function join(string $key): string
    {
        return home_url("/newbloguser/{$key}/");
    }
}
