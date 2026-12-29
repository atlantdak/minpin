<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Team;

use MinPin\Core\Capabilities\CapabilityRegistry;

/** The users of the current site and what WordPress says about them. All WordPress calls of the Team screen are here. */
class SiteUsers
{
    /**
     * @param list<string> $roles holders of any of them
     * @param string $search part of a name, email or login; '' finds everybody
     * @return array{users: list<TeamUser>, total: int}
     */
    public function withRoles(array $roles, int $page, int $perPage, string $search = ''): array
    {
        $query = new \WP_User_Query(($search === '' ? [] : [
            'search'         => '*' . $search . '*',
            'search_columns' => ['display_name', 'user_email', 'user_login'],
        ]) + [
            'role__in'    => $roles,
            'orderby'     => ['display_name' => 'ASC', 'ID' => 'ASC'],
            'number'      => $perPage,
            'paged'       => $page,
            'count_total' => true,
        ]);

        return ['users' => array_map(self::user(...), array_values($query->get_results())), 'total' => (int) $query->get_total()];
    }

    /** @return list<TeamUser> */
    public function search(string $text, bool $byAccount, int $limit): array
    {
        $query = new \WP_User_Query([
            'search'         => '*' . $text . '*',
            'search_columns' => $byAccount ? ['display_name', 'user_email', 'user_login'] : ['display_name'],
            'orderby'        => ['display_name' => 'ASC', 'ID' => 'ASC'],
            'number'         => $limit,
            'count_total'    => false,
        ]);

        return array_map(self::user(...), array_values($query->get_results()));
    }

    /** Null for a user of another site of the network, exactly as for one that does not exist. */
    public function find(int $id): ?TeamUser
    {
        $user = $id > 0 ? get_userdata($id) : false;

        return $user instanceof \WP_User && is_user_member_of_blog($id) ? self::user($user) : null;
    }

    public function currentId(): int
    {
        return get_current_user_id();
    }

    public function currentCan(string $cap, mixed ...$args): bool
    {
        return current_user_can($cap, ...$args);
    }

    public function can(int $userId, string $cap): bool
    {
        return user_can($userId, $cap);
    }

    public function isSuperAdmin(int $userId): bool
    {
        return is_multisite() && is_super_admin($userId);
    }

    public function isNetwork(): bool
    {
        return is_multisite();
    }

    /** One account serves every site of a network: a change here would be seen there. */
    public function isOnOtherSites(int $userId): bool
    {
        return is_multisite() && array_diff(array_keys(get_blogs_of_user($userId, true)), [get_current_blog_id()]) !== [];
    }

    public function roleCan(string $role, string $cap): bool
    {
        return (bool) (get_role($role)->capabilities[$cap] ?? false);
    }

    /** @return list<string> roles the current user may give, as WordPress's own Users screen sees them */
    public function editableRoles(): array
    {
        require_once ABSPATH . 'wp-admin/includes/user.php';

        return array_map('strval', array_keys(get_editable_roles()));
    }

    /** MinPin's own roles are called as on the Team screen. */
    public function roleName(string $role): string
    {
        return in_array($role, CapabilityRegistry::ROLES, true)
            ? RoleGuide::name($role)
            : translate_user_role(wp_roles()->role_names[$role] ?? $role);
    }

    /**
     * Adds first, so that the user is never without a role in between. Roles not named here stay.
     *
     * @param list<string> $remove
     */
    public function changeRoles(int $id, ?string $add, array $remove): void
    {
        $user = new \WP_User($id);
        if ($add !== null) {
            $user->add_role($add);
        }
        foreach ($remove as $role) {
            $user->remove_role($role);
        }
    }

    private static function user(\WP_User $user): TeamUser
    {
        return new TeamUser((int) $user->ID, (string) $user->display_name, (string) $user->user_email, array_values(array_map('strval', $user->roles)));
    }
}
