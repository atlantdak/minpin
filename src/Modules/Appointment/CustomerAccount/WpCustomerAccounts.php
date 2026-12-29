<?php

declare(strict_types=1);

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Messages for the log and for JSON answers, not HTML.

namespace MinPin\Modules\Appointment\CustomerAccount;

use MinPin\Core\Capabilities\CapabilityRegistry;
use MinPin\WordPress\Accounts\AccountLinks;

/** WordPress accounts of customers. */
class WpCustomerAccounts
{
    /** Whether anybody on this WordPress, also on another site of the network, uses the address. */
    public function exists(string $email): bool
    {
        return email_exists($email) !== false || username_exists($email) !== false;
    }

    /**
     * An account with the customer role only and a password nobody knows.
     *
     * @throws \RuntimeException
     */
    public function create(string $email, string $firstName, string $lastName, string $displayName): int
    {
        if (get_role(CapabilityRegistry::ROLE_CUSTOMER) === null) {
            throw new \RuntimeException('The customer role is missing.');
        }

        // The nicename is public (author pages), so it is not made from the email.
        $nicename = 'customer-' . strtolower(wp_generate_password(12, false));
        $userId   = wp_insert_user([
            'user_login'           => strlen($email) <= 60 && validate_username($email) ? $email : $nicename,
            'user_email'           => $email,
            'user_pass'            => wp_generate_password(32, true, true),
            'user_nicename'        => $nicename,
            'first_name'           => $firstName,
            'last_name'            => $lastName,
            'nickname'             => $displayName !== '' ? $displayName : $nicename,
            'display_name'         => $displayName !== '' ? $displayName : $nicename,
            'role'                 => CapabilityRegistry::ROLE_CUSTOMER,
            'show_admin_bar_front' => 'false',
        ]);
        if (is_wp_error($userId)) {
            throw new \RuntimeException($userId->get_error_message());
        }

        return (int) $userId;
    }

    /** Takes back an account just made. */
    public function delete(int $userId): void
    {
        if (is_multisite()) {
            require_once ABSPATH . 'wp-admin/includes/ms.php';
            wpmu_delete_user($userId);

            return;
        }
        require_once ABSPATH . 'wp-admin/includes/user.php';
        wp_delete_user($userId);
    }

    /** The page of WordPress where the customer chooses a password. */
    public function setupUrl(int $userId): string
    {
        // Forbidden by the site: there the customer asks for a link.
        return (new AccountLinks())->password($userId) ?? wp_lostpassword_url();
    }
}
