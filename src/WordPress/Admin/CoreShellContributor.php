<?php
// src/WordPress/Admin/CoreShellContributor.php
declare(strict_types=1);

namespace MinPin\WordPress\Admin;

/**
 * Core contributor owned by admin infrastructure (not a feature module).
 * Contributes the 'home' route so RouteRegistry always contains a safe
 * fallback module, and reserves the dashboard capability. Also owns the
 * 'activity' route: the bell in the top bar is shell chrome, not part
 * of any feature module, so its "See all" destination lives here too.
 */
final class CoreShellContributor extends BaseAdminContributor
{
    public function contributeRoutes(): array
    {
        $home = [
            'module' => 'home',
            'capability' => 'minpin_view_dashboard',
            'menu' => [
                'label' => __('Overview', 'minpin'),
                'icon' => 'dashicons-dashboard',
                'position' => 1,
                'group' => 'workspace',
            ],
            'route' => [
                'defaultView' => 'overview',
                'supportedViews' => ['overview'],
                'supportedTabs' => [],
                'entityParam' => null,
                'aliases' => [],
            ],
        ];
        $this->validateRouteEntry($home);

        $activity = [
            'module' => 'activity',
            // Same capability the bell and its REST routes already gate on
            // (see ActivityController::READ_CAP) — declared once, by
            // AppointmentModule::contributeCapabilities(), not re-declared here.
            'capability' => 'minpin_read_bookings',
            'menu' => [
                'label' => __('Activity', 'minpin'),
                'icon' => 'dashicons-bell',
                'position' => 90,
                'group' => 'system',
                // Reachable only via the bell's "See all" button — never in the
                // SPA sidebar or the WordPress admin menu.
                'hidden' => true,
            ],
            'route' => [
                'defaultView' => 'list',
                'supportedViews' => ['list'],
                'supportedTabs' => [],
                'entityParam' => null,
                'aliases' => [],
            ],
        ];
        $this->validateRouteEntry($activity);

        $auditLog = [
            'module' => 'audit-log',
            'capability' => 'minpin_view_audit_log',
            'menu' => [
                'label' => __('Audit log', 'minpin'),
                'icon' => 'dashicons-list-view',
                'position' => 80,
                'group' => 'system',
            ],
            'route' => [
                'defaultView' => 'list',
                'supportedViews' => ['list'],
                'supportedTabs' => [],
                'entityParam' => null,
                'aliases' => [],
            ],
        ];
        $this->validateRouteEntry($auditLog);

        $profile = [
            'module' => 'profile',
            'capability' => 'minpin_view_dashboard',
            'menu' => [
                'label' => __('Your profile', 'minpin'),
                'icon' => 'dashicons-admin-users',
                'position' => 91,
                'group' => 'system',
                // Opened from the account menu.
                'hidden' => true,
            ],
            'route' => [
                'defaultView' => 'edit',
                'supportedViews' => ['edit'],
                'supportedTabs' => [],
                'entityParam' => null,
                'aliases' => [],
            ],
        ];
        $this->validateRouteEntry($profile);

        return [
            'home' => $home,
            'activity' => $activity,
            'audit-log' => $auditLog,
            'profile' => $profile,
        ];
    }

    public function contributeCapabilities(): array
    {
        return ['minpin_view_dashboard'];
    }
}
