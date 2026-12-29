<?php

declare(strict_types=1);

namespace MinPin\Core\Capabilities;

/**
 * The single declaration of every MinPin capability.
 *
 * One entry per capability: which roles receive it, and whether it is exposed
 * to the admin SPA boot map. Both the capability providers and
 * AppointmentModule::contributeCapabilities() read from here, which is what
 * makes declared-vs-granted drift structurally impossible.
 *
 * Granularity rule: one `manage` capability per resource covering
 * create/update/delete; a separate `read` capability only where the data is
 * sensitive; ownership is never a capability — that is scope.
 *
 */
final class CapabilityRegistry
{
    public const ROLE_ADMIN = 'administrator';
    public const ROLE_MANAGER = 'minpin_appointment_manager';
    public const ROLE_EMPLOYEE = 'minpin_appointment_employee';
    /** A client with an account on the site: no MinPin capability, no admin bar. */
    public const ROLE_CUSTOMER = 'minpin_appointment_customer';
    /** Every booking and customer; no payments, catalogue or settings. */
    public const ROLE_RECEPTIONIST = 'minpin_appointment_receptionist';
    /** Bookings at the locations in the weekly schedule of the linked employee. */
    public const ROLE_BRANCH_MANAGER = 'minpin_appointment_branch_manager';
    /** Reads every booking, payment and report; changes nothing. */
    public const ROLE_ACCOUNTANT = 'minpin_appointment_accountant';

    /** Every role that receives MinPin capabilities. */
    public const ROLES = [
        self::ROLE_ADMIN, self::ROLE_MANAGER, self::ROLE_EMPLOYEE,
        self::ROLE_RECEPTIONIST, self::ROLE_BRANCH_MANAGER, self::ROLE_ACCOUNTANT,
    ];

    /**
     * Roles MinPin creates once per site and does not restore (SeededRoles); on uninstall it
     * removes them. They also hold seededBaseCapsFor().
     */
    public const SEEDED_ROLES = [self::ROLE_MANAGER, self::ROLE_EMPLOYEE, self::ROLE_CUSTOMER];

    /** Roles MinPin creates, restores and removes itself. */
    public const OWNED_ROLES = [self::ROLE_RECEPTIONIST, self::ROLE_BRANCH_MANAGER, self::ROLE_ACCOUNTANT];

    /**
     * What an owned role needs to enter wp-admin while the site lets staff in (WordPressAccess),
     * as the employee role has it:
     * WordPress's own `read`, and `view_admin_dashboard`, which WooCommerce asks for before
     * letting a non-editor in. Neither opens any MinPin data.
     */
    public const OWNED_ROLE_BASE_CAPS = ['read' => true, 'view_admin_dashboard' => true];

    /**
     * Declared (they reach the boot map and may be checked in code) but deliberately
     * granted to no role by MinPin. The drift guard exempts exactly these.
     *
     * @var array<string, string> capability => why it is granted to nobody
     */
    public const DECLARED_NOT_GRANTED = [];

    /**
     * capability => [roles that receive it, whether it reaches the SPA boot map]
     *
     * The employee column is scoped: it pairs the booking caps with
     * minpin_read_own_bookings and never holds minpin_read_all_bookings or an unscoped surface
     * (ScopedRolesHoldOnlyScopedSurfacesTest). Scope is enforced at repository level.
     * minpin_manage_employees is a scoped surface for it: own employee record and own schedule.
     * The branch manager holds the same column with minpin_read_location_bookings instead.
     * The whole matrix is pinned by RoleMatrixTest and docs/architecture/roles-and-capabilities.md.
     *
     * @return array<string, array{roles: list<string>, boot: bool}>
     */
    public static function all(): array
    {
        $adminAndManager = [self::ROLE_ADMIN, self::ROLE_MANAGER];
        $withScopedStaff = [...$adminAndManager, self::ROLE_EMPLOYEE, self::ROLE_BRANCH_MANAGER];
        $withReceptionist = [...$adminAndManager, self::ROLE_RECEPTIONIST];

        return [
            'minpin_view_dashboard'          => ['roles' => self::ROLES, 'boot' => true],
            'minpin_read_bookings'           => ['roles' => self::ROLES, 'boot' => true],
            'minpin_manage_bookings'         => ['roles' => [...$withScopedStaff, self::ROLE_RECEPTIONIST], 'boot' => true],
            // Spec §17.3 (D18): confirm a booking over an employee's break or lunch. A scoped
            // employee may do so only on their own reservations: the per-reservation
            // $allowBreaksFor in BookingWritePipeline::validateReservationDiff().
            'minpin_book_during_breaks'      => ['roles' => $withScopedStaff, 'boot' => true],
            'minpin_manage_services'         => ['roles' => $adminAndManager, 'boot' => true],
            // Owner decision (PR #69): the employee opens and edits their own card and their own
            // schedule. Scoped like bookings — EmployeesController lets a restricted scope read and
            // PATCH only the linked record's personal fields (no create/delete/batch), and
            // SchedulesController only the linked employee's schedule, never adding a location.
            'minpin_manage_employees'        => ['roles' => $withScopedStaff, 'boot' => true],
            // Spec D6: linking an employee to a WordPress account grants that account the
            // employee's booking scope — a separate, privileged act, not implied by
            // minpin_manage_employees, and never held by the employee: they cannot link or unlink
            // their own record.
            'minpin_assign_user_to_employee' => ['roles' => $adminAndManager, 'boot' => true],
            'minpin_manage_locations'        => ['roles' => $adminAndManager, 'boot' => true],
            'minpin_manage_customers'        => ['roles' => $withReceptionist, 'boot' => true],
            // Erasing (GDPR) and hard-deleting a customer cannot be undone, so it is not part of
            // minpin_manage_customers — the one exception to "one manage capability" (D1).
            'minpin_erase_customers'         => ['roles' => $adminAndManager, 'boot' => true],
            // Works only together with minpin_read_location_bookings: reads the customers with a booking
            // in those locations (UnscopedSurfaceGate, ScopedCustomerRepository).
            'minpin_read_customers'          => ['roles' => [self::ROLE_BRANCH_MANAGER], 'boot' => true],
            'minpin_read_customers_pii'      => ['roles' => $withReceptionist, 'boot' => true],
            'minpin_read_employee_contacts'  => ['roles' => $adminAndManager, 'boot' => true],
            'minpin_manage_payments'         => ['roles' => $adminAndManager, 'boot' => true],
            // The receptionist sees who has paid; taking and giving back money stays with the manager
            // (owner decision, 2026-12-29).
            'minpin_read_payments'           => ['roles' => [...$withScopedStaff, self::ROLE_RECEPTIONIST, self::ROLE_ACCOUNTANT], 'boot' => true],
            'minpin_manage_coupons'          => ['roles' => $adminAndManager, 'boot' => true],
            'minpin_view_activity_log'       => ['roles' => $adminAndManager, 'boot' => true],
            // Who did what, access and settings changes included: the whole log, which no scope can
            // narrow. minpin_view_activity_log only opens the Overview widget.
            'minpin_view_audit_log'          => ['roles' => [self::ROLE_ADMIN], 'boot' => true],
            'minpin_manage_settings'         => ['roles' => [self::ROLE_ADMIN], 'boot' => true],

            // Scope, not permission: holding either narrows minpin_read_bookings to
            // the rows the rule matches. Rule (a) is the employee's, rule (b) the
            // branch manager's; an account without a linked employee matches nothing under either.
            'minpin_read_own_bookings'       => ['roles' => [self::ROLE_EMPLOYEE], 'boot' => true],
            'minpin_read_location_bookings'  => ['roles' => [self::ROLE_BRANCH_MANAGER], 'boot' => true],
            // Unrestricted booking access is a grant, not the absence of a scope cap (decision 1):
            // minpin_read_bookings without this or a scope cap resolves to deny-all. Never held
            // together with a scope cap (ScopedRolesHoldOnlyScopedSurfacesTest).
            'minpin_read_all_bookings'       => ['roles' => [...$withReceptionist, self::ROLE_ACCOUNTANT], 'boot' => true],

            // WordPress grants this natively to administrators; MinPin never grants it.
            // Declared for boot because the SPA gates the hard-delete action on it
            // (BookingDetailView.tsx:146) and the boot map is built only from this list.
            'manage_options'                => ['roles' => [], 'boot' => true],
        ];
    }

    /**
     * Capabilities a role receives, in the shape CapabilitiesManager expects.
     *
     * @return array<string, bool>
     */
    public static function grantsFor(string $role): array
    {
        $grants = [];
        foreach (self::all() as $capability => $definition) {
            if (in_array($role, $definition['roles'], true)) {
                $grants[$capability] = true;
            }
        }

        return $grants;
    }

    /**
     * What a seeded role holds besides grantsFor(): WordPress's own capabilities, given once by
     * SeededRoles. Only what the MinPin screens use: a manager who also works with the
     * content of the site gets the Editor role of WordPress besides.
     *
     * @return array<string, bool>
     */
    public static function seededBaseCapsFor(string $role): array
    {
        return match ($role) {
            self::ROLE_MANAGER  => ['list_users' => true] + self::OWNED_ROLE_BASE_CAPS,
            self::ROLE_EMPLOYEE => self::OWNED_ROLE_BASE_CAPS,
            default             => [],
        };
    }

    /**
     * Capability names the admin SPA boot map should evaluate.
     *
     * @return list<string>
     */
    public static function declaredForBoot(): array
    {
        $declared = [];
        foreach (self::all() as $capability => $definition) {
            if ($definition['boot']) {
                $declared[] = $capability;
            }
        }

        return $declared;
    }
}
