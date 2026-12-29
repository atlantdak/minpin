<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Team;

use MinPin\Core\Capabilities\CapabilityRegistry;
use MinPin\Modules\Appointment\Scope\BookingScope;

/**
 * Whom the current user may change, and which roles they may give. Nobody changes themselves, an
 * administrator, a super admin or a person who can do anything they can't; WordPress has the last word.
 *
 * Whoever changes the team stays able to: they can't touch themselves or another administrator, so
 * the last one can't be lost here.
 */
final class TeamRights
{
    /** What WordPress and WooCommerce give that opens more than content. */
    private const SITE_POWERS = [
        'manage_options', 'list_users', 'create_users', 'edit_users', 'promote_users', 'delete_users', 'remove_users',
        'activate_plugins', 'install_plugins', 'edit_plugins', 'update_plugins', 'delete_plugins', 'update_core',
        'switch_themes', 'install_themes', 'edit_themes', 'edit_theme_options', 'edit_files', 'import', 'export',
        'unfiltered_html', 'unfiltered_upload', 'manage_woocommerce',
    ];

    /** These narrow what another capability opens, so an administrator does not hold them. */
    private const NARROWING = [BookingScope::CAP_OWN, BookingScope::CAP_LOCATION, 'minpin_read_customers'];

    public function __construct(private readonly SiteUsers $users)
    {
    }

    /** @return list<string> MinPin roles the current user may give: none that can do more than they can */
    public function assignable(): array
    {
        return array_values(array_filter(
            array_intersect(RoleGuide::teamRoles(), $this->users->editableRoles()),
            fn (string $role): bool => !$this->isMore(fn (string $cap): bool => $this->users->roleCan($role, $cap)),
        ));
    }

    /** Why the current user may not change this one's role: self | administrator | not_allowed. */
    public function roleLock(TeamUser $user): ?string
    {
        return $this->personLock($user) ?? match (true) {
            !$this->users->currentCan('promote_user', $user->id),
            array_diff(TeamRoles::teamRolesOf($user), $this->users->editableRoles()) !== [] => 'not_allowed',
            default                                                                        => null,
        };
    }

    /** Why they may not change the name, email, password or sessions: also `network`, an account shared by several sites. */
    public function accountLock(TeamUser $user): ?string
    {
        return $this->personLock($user) ?? match (true) {
            $this->users->isOnOtherSites($user->id)            => 'network',
            !$this->users->currentCan('edit_user', $user->id) => $this->users->isNetwork() ? 'network' : 'not_allowed',
            default                                           => null,
        };
    }

    private function personLock(TeamUser $user): ?string
    {
        return match (true) {
            $user->id === $this->users->currentId()                                => 'self',
            in_array(CapabilityRegistry::ROLE_ADMIN, $user->roles, true),
            $this->users->isSuperAdmin($user->id),
            $this->users->can($user->id, 'manage_options')                         => 'administrator',
            $this->isMore(fn (string $cap): bool => $this->users->can($user->id, $cap)) => 'not_allowed',
            default                                                                => null,
        };
    }

    /** @param \Closure(string): bool $has */
    private function isMore(\Closure $has): bool
    {
        $powers = array_diff([...self::SITE_POWERS, ...array_keys(CapabilityRegistry::all())], self::NARROWING);
        foreach ($powers as $cap) {
            if ($has($cap) && !$this->users->currentCan($cap)) {
                return true;
            }
        }

        return false;
    }
}
