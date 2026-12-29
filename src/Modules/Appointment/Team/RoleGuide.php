<?php

declare(strict_types=1);

namespace MinPin\Modules\Appointment\Team;

use MinPin\Core\Capabilities\CapabilityRegistry;

/**
 * What each role can do, in words. Who holds what comes from CapabilityRegistry; only the wording
 * lives here, and RoleGuideTest fails when a capability has none.
 */
final class RoleGuide
{
    /** Granted by WordPress, not by the registry. */
    private const WORDPRESS_CAPS = ['manage_options' => [CapabilityRegistry::ROLE_ADMIN]];

    /**
     * The roles given and taken away on the Team screen: every MinPin role of the staff. The
     * administrator belongs to WordPress, and the customer is not staff.
     *
     * @return list<string>
     */
    public static function teamRoles(): array
    {
        return array_values(array_diff(CapabilityRegistry::ROLES, [CapabilityRegistry::ROLE_ADMIN]));
    }

    /** @return list<array{key: string, name: string, description: string}> */
    public static function roles(): array
    {
        return array_map(
            static fn (string $role): array => ['key' => $role, 'name' => self::name($role), 'description' => self::description($role)],
            CapabilityRegistry::ROLES,
        );
    }

    /** @return list<array{key: string, label: string, permissions: list<array{key: string, label: string, hint: ?string, roles: list<string>}>}> */
    public static function groups(): array
    {
        $registry = CapabilityRegistry::all();
        $groups   = [];
        foreach (self::texts() as $key => [$label, $permissions]) {
            $rows = [];
            foreach ($permissions as $cap => $text) {
                [$name, $hint] = (array) $text + [1 => null];
                $rows[]        = [
                    'key'   => $cap,
                    'label' => $name,
                    'hint'  => $hint,
                    'roles' => array_values(self::WORDPRESS_CAPS[$cap] ?? $registry[$cap]['roles']),
                ];
            }
            $groups[] = ['key' => $key, 'label' => $label, 'permissions' => $rows];
        }

        return $groups;
    }

    public static function name(string $role): string
    {
        return match ($role) {
            CapabilityRegistry::ROLE_ADMIN          => __('Administrator', 'minpin'),
            CapabilityRegistry::ROLE_MANAGER        => __('Manager', 'minpin'),
            CapabilityRegistry::ROLE_EMPLOYEE       => __('Employee', 'minpin'),
            CapabilityRegistry::ROLE_RECEPTIONIST   => __('Receptionist', 'minpin'),
            CapabilityRegistry::ROLE_BRANCH_MANAGER => __('Branch manager', 'minpin'),
            CapabilityRegistry::ROLE_ACCOUNTANT     => __('Accountant', 'minpin'),
        };
    }

    private static function description(string $role): string
    {
        return match ($role) {
            CapabilityRegistry::ROLE_ADMIN          => __('The site administrator of WordPress. Full access, including settings.', 'minpin'),
            CapabilityRegistry::ROLE_MANAGER        => __('Runs the business: every booking, customer, payment, service and employee. Can also edit the site’s pages and posts, but not settings.', 'minpin'),
            CapabilityRegistry::ROLE_EMPLOYEE       => __('Sees and changes only their own bookings and schedule. Needs a linked employee.', 'minpin'),
            CapabilityRegistry::ROLE_RECEPTIONIST   => __('Works at the front desk with every booking and customer. Sees payments, but cannot record or refund them. No services or employees.', 'minpin'),
            CapabilityRegistry::ROLE_BRANCH_MANAGER => __('Manages bookings and shifts at the locations from their own weekly schedule. Needs a linked employee.', 'minpin'),
            CapabilityRegistry::ROLE_ACCOUNTANT     => __('Reads every booking, payment and report. Changes nothing.', 'minpin'),
        };
    }

    /** @return array<string, array{string, array<string, string|array{string, string}>}> group => [label, capability => label or [label, hint]] */
    private static function texts(): array
    {
        return [
            'bookings' => [__('Bookings', 'minpin'), [
                'minpin_view_dashboard'         => __('Open the Overview page', 'minpin'),
                'minpin_read_bookings'          => __('Open the bookings', 'minpin'),
                'minpin_read_all_bookings'      => __('See every booking', 'minpin'),
                'minpin_read_location_bookings' => [
                    __('See only the bookings at their locations', 'minpin'),
                    __('The locations come from the weekly schedule of the linked employee.', 'minpin'),
                ],
                'minpin_read_own_bookings'      => __('See only their own bookings', 'minpin'),
                'minpin_manage_bookings'        => __('Add and change the bookings they see', 'minpin'),
                'minpin_book_during_breaks'     => [
                    __('Book a visit during a break', 'minpin'),
                    __('Employees and branch managers: only for their own visits.', 'minpin'),
                ],
            ]],
            'customers' => [__('Customers', 'minpin'), [
                'minpin_manage_customers'   => __('See, add and change every customer', 'minpin'),
                'minpin_read_customers'     => __('See the customers with bookings at their locations', 'minpin'),
                'minpin_read_customers_pii' => __('See customers’ emails and phone numbers', 'minpin'),
                'minpin_erase_customers'    => __('Delete customers and erase their data', 'minpin'),
            ]],
            'money' => [__('Money', 'minpin'), [
                'minpin_read_payments'   => __('See the payments of the bookings they see', 'minpin'),
                'minpin_manage_payments' => __('Record payments and make refunds', 'minpin'),
                'minpin_manage_coupons'  => __('Manage coupons', 'minpin'),
            ]],
            'business' => [__('Team and services', 'minpin'), [
                'minpin_manage_employees'        => [
                    __('Change employees and schedules', 'minpin'),
                    __('Employees: only their own card and schedule. Branch managers: also their colleagues’ shifts at their locations.', 'minpin'),
                ],
                'minpin_read_employee_contacts'  => __('See every employee’s email and phone number', 'minpin'),
                'minpin_assign_user_to_employee' => __('Link WordPress users to employees and customers', 'minpin'),
                'minpin_manage_services'         => __('Manage services', 'minpin'),
                'minpin_manage_locations'        => __('Manage locations', 'minpin'),
            ]],
            'site' => [__('Site', 'minpin'), [
                'minpin_view_activity_log' => __('See recent actions on the Overview page', 'minpin'),
                'minpin_view_audit_log'    => __('See the audit log', 'minpin'),
                'minpin_manage_settings'   => __('Change the settings', 'minpin'),
                'manage_options'          => __('Set up payments, give roles and delete bookings for good', 'minpin'),
            ]],
        ];
    }
}
