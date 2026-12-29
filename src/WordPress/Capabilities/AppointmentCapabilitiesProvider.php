<?php

declare(strict_types=1);

namespace MinPin\WordPress\Capabilities;

use MinPin\Core\Capabilities\CapabilitiesManager;
use MinPin\Core\Capabilities\CapabilityRegistry;
use MinPin\Core\Capabilities\SeededRoles;

class AppointmentCapabilitiesProvider
{
    /**
     * Grants come from CapabilityRegistry so that the set granted here and the
     * set declared to the SPA cannot drift.
     *
     * The roles the plugin owns are registered as roles too, so CapabilitiesManager creates them on
     * activation, restores them on init and removes them on uninstall. The manager, employee and
     * customer roles are created on init, once.
     */
    public static function register(CapabilitiesManager $manager): void
    {
        foreach (CapabilityRegistry::ROLES as $role) {
            $grants = CapabilityRegistry::grantsFor($role);
            if ($grants !== []) {
                $manager->addRoleCapabilities($role, $grants);
            }
        }

        $manager->registerSeededRoles(new SeededRoles(self::displayName(...)));

        foreach (CapabilityRegistry::OWNED_ROLES as $role) {
            $manager->registerRole(
                $role,
                static fn (): string => self::displayName($role),
                CapabilityRegistry::OWNED_ROLE_BASE_CAPS + CapabilityRegistry::grantsFor($role),
            );
        }
    }

    private static function displayName(string $role): string
    {
        return match ($role) {
            CapabilityRegistry::ROLE_MANAGER        => __('Appointment Manager', 'minpin'),
            CapabilityRegistry::ROLE_EMPLOYEE       => __('Appointment Employee', 'minpin'),
            CapabilityRegistry::ROLE_CUSTOMER       => __('Appointment Customer', 'minpin'),
            CapabilityRegistry::ROLE_RECEPTIONIST   => __('Appointment Receptionist', 'minpin'),
            CapabilityRegistry::ROLE_BRANCH_MANAGER => __('Appointment Branch Manager', 'minpin'),
            CapabilityRegistry::ROLE_ACCOUNTANT     => __('Appointment Accountant', 'minpin'),
            default                                 => $role,
        };
    }
}
