<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Team;

use MinPin\Core\Capabilities\CapabilityRegistry;
use MinPin\WordPress\Rest\AuditPipelineStage;
use MinPin\WordPress\Rest\ErrorFactory;
use WP_Error;

/**
 * Who holds a MinPin role on this site, and giving, changing or taking it away.
 *
 * Only the roles of RoleGuide::teamRoles() are ever added or removed; every other role of the user
 * stays. Who may change whom is decided by TeamRights.
 */
final class TeamRoles
{
    public const PER_PAGE = 20;
    public const MIN_SEARCH = 2;
    private const SEARCH_LIMIT = 10;
    /** What a user is left with when the MinPin role was their only one: it opens nothing. */
    private const FALLBACK_ROLE = 'subscriber';

    public function __construct(
        private readonly SiteUsers $users,
        private readonly BookingAccess $access,
        private readonly AuditPipelineStage $audit,
        private readonly TeamRights $rights,
    ) {
    }

    /** Members are searched by email too, so only by those who see emails. */
    public function canSearchMembers(): bool
    {
        return $this->seesEmails();
    }

    /** @return array{items: list<array<string, mixed>>, total: int, page: int, per_page: int} */
    public function members(int $page, string $search = ''): array
    {
        $found = $this->users->withRoles(CapabilityRegistry::ROLES, $page, self::PER_PAGE, $this->canSearchMembers() ? self::searchText($search) : '');

        return [
            'items'    => array_map($this->describe(...), $found['users']),
            'total'    => $found['total'],
            'page'     => $page,
            'per_page' => self::PER_PAGE,
        ];
    }

    /** @return list<array<string, mixed>> */
    public function search(string $text): array
    {
        $text = self::searchText($text);
        if (mb_strlen($text) < self::MIN_SEARCH) {
            return [];
        }
        $seesEmails = $this->seesEmails();
        $found      = $this->users->search($text, $seesEmails, self::SEARCH_LIMIT);
        if (!$seesEmails) {
            // WordPress names a user by their login, often an email: finding them by a part of it would confirm it.
            $found = array_values(array_filter($found, static fn (TeamUser $user): bool => !self::looksLikeEmail($user->name)));
        }

        return array_map($this->describe(...), $found);
    }

    /** @return array<string, mixed>|WP_Error */
    public function give(int $userId, string $role): array|WP_Error
    {
        $user = $this->changeable($userId);
        if ($user instanceof WP_Error) {
            return $user;
        }
        if (!in_array($role, $this->rights->assignable(), true)) {
            return self::refused(__('You can’t give this role.', 'minpin'));
        }

        $had = self::teamRolesOf($user);
        if ($had === [$role]) {
            return $this->describe($user);
        }

        return $this->change($user, in_array($role, $had, true) ? null : $role, array_values(array_diff($had, [$role])), 'role_changed');
    }

    /**
     * @param string $outcome what the administrator was told the user is left with (outcomeFor());
     *                        a different answer now means the roles have changed since
     * @return array<string, mixed>|WP_Error
     */
    public function takeAway(int $userId, string $outcome): array|WP_Error
    {
        $user = $this->changeable($userId);
        if ($user instanceof WP_Error) {
            return $user;
        }
        $had = self::teamRolesOf($user);
        if ($had === []) {
            return $this->describe($user);
        }
        $actual = $this->outcomeFor($user);
        if ($outcome !== $actual) {
            return ErrorFactory::custom(
                'minpin_team_role_outcome_changed',
                __('This user’s roles have changed. Look at them again before removing the role.', 'minpin'),
                409,
            );
        }

        return $this->change($user, $actual === 'subscriber' ? self::FALLBACK_ROLE : null, $had, 'role_removed');
    }

    /** What is left after the MinPin roles are gone: other_roles | subscriber | no_role. */
    private function outcomeFor(TeamUser $user): string
    {
        return match (true) {
            array_diff($user->roles, RoleGuide::teamRoles()) !== []                      => 'other_roles',
            in_array(self::FALLBACK_ROLE, $this->users->editableRoles(), true)           => 'subscriber',
            default                                                                      => 'no_role',
        };
    }

    /**
     * @param list<string> $remove
     * @return array<string, mixed>|WP_Error
     */
    private function change(TeamUser $user, ?string $add, array $remove, string $action): array|WP_Error
    {
        $this->users->changeRoles($user->id, $add, $remove);

        $after = $this->users->find($user->id);
        $now   = $after === null ? [] : $after->roles;
        if ($now !== $user->roles) {
            $this->audit->record(
                'user',
                $user->id,
                $action,
                before: ['role' => implode(', ', self::teamRolesOf($user))],
                after: ['role' => $after === null ? '' : implode(', ', self::teamRolesOf($after))],
                // A name that is an email stays out of the log; the number is enough.
                details: self::looksLikeEmail($user->name) ? [] : ['label' => $user->name],
            );
        }
        if ($after === null || ($add !== null && !in_array($add, $now, true)) || array_intersect($remove, $now) !== []) {
            return ErrorFactory::custom('minpin_team_role_not_saved', __('WordPress did not save the role. Try again.', 'minpin'), 500);
        }

        return $this->describe($after);
    }

    private function changeable(int $userId): TeamUser|WP_Error
    {
        $user = $this->users->find($userId);
        if ($user === null) {
            return ErrorFactory::custom('minpin_team_user_not_found', __('User not found.', 'minpin'), 404);
        }

        return match ($this->rights->roleLock($user)) {
            null            => $user,
            'self'          => self::refused(__('You can’t change your own role.', 'minpin')),
            'administrator' => self::refused(__('Administrators are changed on the WordPress Users screen.', 'minpin')),
            default         => self::refused(__('You can’t change this user’s role.', 'minpin')),
        };
    }

    /** @return array<string, mixed> */
    public function describe(TeamUser $user): array
    {
        $seesEmails = $this->seesEmails();
        $roles      = array_values(array_intersect(CapabilityRegistry::ROLES, $user->roles));
        $access     = $roles === [] ? ['employee' => null, 'locations' => [], 'problem' => null] : $this->access->of($user->id);

        return [
            'id'            => $user->id,
            'name'          => $user->name !== '' && ($seesEmails || !self::looksLikeEmail($user->name)) ? $user->name : '#' . $user->id,
            'email'         => $seesEmails ? $user->email : null,
            'roles'         => $roles,
            'other_roles'   => array_map($this->users->roleName(...), array_values(array_diff($user->roles, CapabilityRegistry::ROLES))),
            ...$access,
            'locked'         => $this->rights->roleLock($user),
            'account_locked' => $this->rights->accountLock($user),
            'after_removal'  => $this->outcomeFor($user),
        ];
    }

    private function seesEmails(): bool
    {
        return $this->users->currentCan('list_users');
    }

    /** The asterisks around the text are ours; its own would turn a name into a pattern. */
    private static function searchText(string $text): string
    {
        return trim($text, "* \t\n\r");
    }

    public static function looksLikeEmail(string $name): bool
    {
        return str_contains($name, '@');
    }

    /** @return list<string> */
    public static function teamRolesOf(TeamUser $user): array
    {
        return array_values(array_intersect(RoleGuide::teamRoles(), $user->roles));
    }

    private static function refused(string $message): WP_Error
    {
        return ErrorFactory::custom('minpin_team_change_refused', $message, 403);
    }
}
