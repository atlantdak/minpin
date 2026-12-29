<?php

declare(strict_types=1);

namespace MinPin\WordPress\Admin\Standalone;

use MinPin\Core\Capabilities\CapabilityRegistry;

/** Who works in MinPin only, and so has nothing to do in wp-admin. */
final class WordPressAccess
{
    /** On by default. */
    public const OPTION = 'minpin_keep_staff_out_of_wordpress';

    /** Capabilities any visitor with an account has: they open nothing in WordPress. */
    private const HARMLESS = ['read', 'level_0', 'view_admin_dashboard'];

    /**
     * A user with MinPin roles whose every other role, and every right given to them alone, adds
     * nothing in WordPress. What the MinPin roles themselves hold does not count.
     */
    public static function isKeptOut(\WP_User $user): bool
    {
        if (!AppAddress::isEnabled() || !get_option(self::OPTION, true)) {
            return false;
        }

        $keptOut = self::hasOnlyMinPinRights($user) && !user_can($user, 'manage_options') && !is_super_admin($user->ID);

        /** A site with roles of its own can decide otherwise. */
        return (bool) apply_filters('minpin_keep_out_of_wordpress', $keptOut, $user);
    }

    public static function mayOpenApp(\WP_User $user): bool
    {
        foreach (array_keys(CapabilityRegistry::all()) as $cap) {
            if (str_starts_with($cap, 'minpin_') && user_can($user, $cap)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Where a kept-out user goes instead of wp-admin.
     *
     * @param array<array-key, mixed> $query of the wp-admin address
     */
    public static function insteadOfAdmin(\WP_User $user, array $query = []): string
    {
        if (self::mayOpenApp($user)) {
            return AppAddress::url(($query['page'] ?? null) === 'minpin' ? $query : []);
        }
        $page = (int) get_option('minpin_customer_account_page', 0);

        return ($page > 0 && get_post_status($page) === 'publish' ? get_permalink($page) : '') ?: home_url('/');
    }

    private static function hasOnlyMinPinRights(\WP_User $user): bool
    {
        $ours  = array_diff([...CapabilityRegistry::ROLES, CapabilityRegistry::ROLE_CUSTOMER], [CapabilityRegistry::ROLE_ADMIN]);
        $roles = array_values($user->roles);
        if (array_intersect($roles, $ours) === []) {
            return false;
        }

        // WordPress keeps roles and personal rights in one list.
        $rights = array_diff_key(array_filter((array) $user->caps), array_flip($roles));
        foreach (array_diff($roles, $ours) as $role) {
            $rights += array_filter((array) (get_role($role)?->capabilities ?? []));
        }
        foreach (array_keys($rights) as $cap) {
            if (!in_array($cap, self::HARMLESS, true) && !str_starts_with((string) $cap, 'minpin_')) {
                return false;
            }
        }

        return true;
    }
}
