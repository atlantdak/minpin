<?php

declare(strict_types=1);

namespace MinPin\Core\Capabilities;

use Closure;

/**
 * Manager, employee and customer roles with the capabilities WordPress itself asks for
 * (CapabilityRegistry::seededBaseCapsFor()), given once per site.
 *
 * Unlike the registry capabilities, these are never restored: a capability or a whole role the
 * administrator removed afterwards stays removed.
 */
final class SeededRoles
{
    public const VERSION_OPTION = 'minpin_security_version';

    /** Changing it gives every site the full set again, including what administrators removed. */
    private const VERSION = '1.0.0';

    /** @param Closure(string): string $displayName role slug => name */
    public function __construct(private readonly Closure $displayName)
    {
    }

    /** @return bool whether the roles were set up in this call */
    public function seed(): bool
    {
        if (get_option(self::VERSION_OPTION, '') === self::VERSION) {
            return false;
        }

        foreach (CapabilityRegistry::SEEDED_ROLES as $role) {
            $caps = CapabilityRegistry::seededBaseCapsFor($role);
            if (get_role($role) === null) {
                add_role($role, ($this->displayName)($role), $caps);
            } else {
                self::addMissing($role, $caps);
            }
        }

        // Roles defined in code ($wp_user_roles) do not outlive the request.
        if (wp_roles()->use_db) {
            update_option(self::VERSION_OPTION, self::VERSION, true);
        }

        return true;
    }

    /** For uninstall. */
    public function remove(): void
    {
        foreach (CapabilityRegistry::SEEDED_ROLES as $role) {
            remove_role($role);
        }

        delete_option(self::VERSION_OPTION);
    }

    /** @param array<string, bool> $caps */
    private static function addMissing(string $roleName, array $caps): void
    {
        $role = get_role($roleName);
        foreach ($role === null ? [] : array_diff_key(array_filter($caps), array_filter($role->capabilities)) as $cap => $grant) {
            $role->add_cap($cap, $grant);
        }
    }
}
