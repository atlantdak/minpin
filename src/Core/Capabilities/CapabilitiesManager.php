<?php
declare(strict_types=1);

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Messages for the log and for JSON answers, not HTML.
namespace MinPin\Core\Capabilities;

use Closure;
use LogicException;

class CapabilitiesManager
{
    /**
     * What MinPin granted, role => capabilities. Tells a capability that MinPin granted and has since
     * withdrawn from the registry (taken back) from one the site owner added (never touched).
     */
    public const GRANTED_OPTION = 'minpin_granted_capabilities';

    /** @var array<string, array{display_name: string|Closure(): string, caps: array<string, bool>}> */
    private array $roles = [];

    /** @var array<string, array<string, bool>> */
    private array $additionalCaps = [];

    private ?SeededRoles $seededRoles = null;

    /** The roles given once per site: ensureApplied() sets them up, removeAll() removes them. */
    public function registerSeededRoles(SeededRoles $seededRoles): void
    {
        $this->seededRoles = $seededRoles;
    }

    /**
     * Register a role MinPin creates, restores and removes itself.
     *
     * An owned role (CapabilityRegistry::OWNED_ROLES) may also carry the wp-admin entry
     * capabilities in CapabilityRegistry::OWNED_ROLE_BASE_CAPS, and nothing else outside its column.
     *
     * @param string|Closure(): string $displayName a closure is called when the role is created:
     *        providers register before init, where a translation must not be loaded yet
     * @param array<string, bool> $caps
     * @throws LogicException When $caps holds a capability CapabilityRegistry does not grant $role.
     */
    public function registerRole(string $role, string|Closure $displayName, array $caps): void
    {
        $isOwned = in_array($role, CapabilityRegistry::OWNED_ROLES, true);
        self::assertRegistryGrants(
            $role,
            $isOwned ? array_diff_key($caps, CapabilityRegistry::OWNED_ROLE_BASE_CAPS) : $caps,
        );

        $this->roles[$role] = [
            'display_name' => $displayName,
            'caps' => $caps,
        ];
    }

    /**
     * Add capabilities to an existing WordPress role.
     *
     * @param array<string, bool> $caps
     * @throws LogicException When $caps holds a capability CapabilityRegistry does not grant $role.
     */
    public function addRoleCapabilities(string $role, array $caps): void
    {
        self::assertRegistryGrants($role, $caps);

        if (!isset($this->additionalCaps[$role])) {
            $this->additionalCaps[$role] = [];
        }
        $this->additionalCaps[$role] = array_merge($this->additionalCaps[$role], $caps);
    }

    /**
     * Apply all registered roles and capabilities to WordPress, and take back what the
     * registry no longer grants.
     */
    public function apply(): void
    {
        $granted = $this->grantedAfterApply(self::capsOfRole(...));
        $this->revokeWithdrawn();

        // Register new roles
        foreach ($this->roles as $role => $data) {
            if (get_role($role) === null) {
                $name = $data['display_name'];
                add_role($role, $name instanceof Closure ? $name() : $name, $data['caps']);
            }
        }

        // Add capabilities to existing roles
        foreach ($this->capsPerRole() as $roleName => $caps) {
            $role = get_role($roleName);
            if ($role === null) {
                continue;
            }
            foreach ($caps as $cap => $grant) {
                $role->add_cap($cap, $grant);
            }
        }

        update_option(self::GRANTED_OPTION, $granted, true);
    }

    /** @return array<string, bool>|null */
    private static function capsOfRole(string $role): ?array
    {
        $wpRole = get_role($role);
        return $wpRole === null ? null : (array) $wpRole->capabilities;
    }

    /** @return array<string, list<string>> */
    private static function granted(): array
    {
        $granted = get_option(self::GRANTED_OPTION, []);
        return is_array($granted) ? array_filter($granted, 'is_array') : [];
    }

    /**
     * Recorded grants the registry no longer holds. The registry decides, not what is registered
     * here: a provider that did not run withdraws nothing.
     *
     * @return array<string, list<string>>
     */
    private static function withdrawn(): array
    {
        $withdrawn = [];
        foreach (self::granted() as $role => $caps) {
            $current = CapabilityRegistry::grantsFor($role);
            if (in_array($role, CapabilityRegistry::OWNED_ROLES, true)) {
                $current += CapabilityRegistry::OWNED_ROLE_BASE_CAPS;
            }
            $withdrawn[$role] = array_values(array_diff($caps, array_keys($current)));
        }

        return array_filter($withdrawn);
    }

    private function revokeWithdrawn(): void
    {
        foreach (self::withdrawn() as $roleName => $caps) {
            $role = get_role($roleName);
            foreach ($role === null ? [] : $caps as $cap) {
                $role->remove_cap($cap);
            }
        }
    }

    /**
     * The record as it stands once every role holds its grants. A capability a role already held
     * when the registry began to grant it was the owner's and stays unrecorded; a role with no
     * record yet (first run) counts all its registry capabilities as MinPin's.
     *
     * @param callable(string): (array<string, bool>|null) $capsOfRole
     * @return array<string, list<string>>
     */
    private function grantedAfterApply(callable $capsOfRole): array
    {
        $granted = self::granted();
        foreach (self::withdrawn() as $role => $caps) {
            $granted[$role] = array_values(array_diff($granted[$role], $caps));
        }
        foreach ($this->capsPerRole() as $role => $caps) {
            $current = $capsOfRole($role) ?? (isset($this->roles[$role]) ? [] : null);
            if ($current === null) {
                continue;
            }
            $known  = $granted[$role] ?? null;
            $grants = array_keys(array_filter($caps));
            $new    = $known === null
                ? $grants
                : array_filter($grants, static fn (string $cap): bool => empty($current[$cap]));
            $granted[$role] = array_values(array_unique([...($known ?? []), ...$new]));
        }

        return array_filter($granted);
    }

    /**
     * Re-apply when any role is missing a capability MinPin grants it — cheap enough to run
     * on every request (reads the already loaded roles; writes only on drift).
     *
     * First sets up the seeded roles of a new site, so that they get their registry
     * capabilities in the same request.
     *
     * Also takes back capabilities MinPin once granted and the registry has since dropped.
     *
     * A role registered here (registerRole) that does not exist is created — an install that
     * upgraded without reactivation. Any other missing role is skipped, as apply() skips it.
     */
    public function ensureApplied(?callable $capsOfRole = null, ?callable $afterRepair = null): void
    {
        $capsOfRole ??= self::capsOfRole(...);
        $seeded = $this->seededRoles?->seed() ?? false;

        if ($this->findMissing($capsOfRole) === [] && self::withdrawn() === []) {
            // An install older than the record: write it, no role changes.
            $granted = $this->grantedAfterApply($capsOfRole);
            if ($granted !== self::granted()) {
                update_option(self::GRANTED_OPTION, $granted, true);
            }
            if (!$seeded) {
                return;
            }
        } else {
            $this->apply();
        }

        // WordPress built the current user's allcaps from the roles before init, so the
        // user whose request triggered the repair would still be refused until the next
        // request. Rebuild them from the repaired roles.
        ($afterRepair ?? static function (): void {
            if (function_exists('wp_get_current_user')) {
                $user = wp_get_current_user();
                if ($user->exists()) {
                    $user->get_role_caps();
                }
            }
        })();
    }

    /**
     * Everything MinPin puts on a role: the capabilities of the roles it registers plus the
     * ones it adds to existing roles.
     *
     * @return array<string, array<string, bool>>
     */
    private function capsPerRole(): array
    {
        $caps = $this->additionalCaps;
        foreach ($this->roles as $role => $data) {
            $caps[$role] = $data['caps'] + ($caps[$role] ?? []);
        }

        return $caps;
    }

    /**
     * Capabilities MinPin grants that a role does not hold, per role. A registered role that
     * does not exist holds none of them.
     *
     * @param callable(string): (array<string, bool>|null) $capsOfRole the role's current
     *        capabilities, or null when the role does not exist
     * @return array<string, list<string>> role => missing capability names
     */
    public function findMissing(callable $capsOfRole): array
    {
        $missing = [];
        foreach ($this->capsPerRole() as $role => $caps) {
            $current = $capsOfRole($role) ?? (isset($this->roles[$role]) ? [] : null);
            if ($current === null) {
                continue;
            }
            foreach ($caps as $cap => $grant) {
                if ($grant && empty($current[$cap])) {
                    $missing[$role][] = $cap;
                }
            }
        }

        return $missing;
    }

    /**
     * Every capability MinPin puts on a role must be one CapabilityRegistry grants that role.
     *
     * This class is the write path to WordPress roles, so the registry is enforced
     * here and not only in tests that inspect it: a direct call cannot hand the
     * employee role minpin_read_bookings before row-level scope exists.
     *
     * @param array<string, bool> $caps
     */
    private static function assertRegistryGrants(string $role, array $caps): void
    {
        $refused = array_keys(array_diff_key($caps, CapabilityRegistry::grantsFor($role)));
        if ($refused === []) {
            return;
        }

        throw new LogicException(sprintf(
            'CapabilityRegistry does not grant %s to role "%s". Grants are declared in CapabilityRegistry::all().',
            implode(', ', $refused),
            $role
        ));
    }

    /**
     * Remove all plugin capabilities and roles. For uninstall.
     */
    public function removeAll(): void
    {
        $granted = self::granted();
        delete_option(self::GRANTED_OPTION);
        $this->seededRoles?->remove();

        // Remove custom roles
        foreach (array_keys($this->roles) as $role) {
            remove_role($role);
        }

        // Remove capabilities from existing roles
        foreach ($this->additionalCaps as $roleName => $caps) {
            $role = get_role($roleName);
            if ($role === null) {
                continue;
            }
            foreach (array_keys($caps) as $cap) {
                $role->remove_cap($cap);
            }
        }

        // And whatever an earlier version granted
        foreach ($granted as $roleName => $caps) {
            $role = get_role($roleName);
            foreach ($role === null ? [] : $caps as $cap) {
                $role->remove_cap($cap);
            }
        }
    }
}
