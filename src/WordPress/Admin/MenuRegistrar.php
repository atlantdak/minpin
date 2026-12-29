<?php
// src/WordPress/Admin/MenuRegistrar.php
declare(strict_types=1);

namespace MinPin\WordPress\Admin;

use MinPin\Modules\Appointment\Scope\UnscopedSurfaceGate;
use MinPin\WordPress\Brand\Brand;
use MinPin\WordPress\Rest\CapChecker;

final class MenuRegistrar
{
    public const PARENT_SLUG = 'minpin';

    public function __construct(private readonly string $menuIcon = 'dashicons-calendar-alt') {}

    public function register(RouteRegistry $registry, callable $renderCallback): void
    {
        $name = Brand::name();
        \add_menu_page(
            $name,
            \esc_html($name),
            'read',
            self::PARENT_SLUG,
            $renderCallback,
            $this->menuIcon,
            25
        );

        $entries = $registry->all();
        $gate    = new UnscopedSurfaceGate(new CapChecker());

        uasort($entries, fn($a, $b) => ($a['menu']['position'] ?? 0) <=> ($b['menu']['position'] ?? 0));

        foreach ($entries as $moduleId => $entry) {
            if (!empty($entry['menu']['hidden'])) {
                // Has a route (e.g. reachable from the notifications bell's
                // "See all") but no WordPress admin menu entry.
                continue;
            }

            if ($gate->withholds($entry['capability'])) {
                // WordPress sees the capability, but the viewer's booking scope closes the screen.
                continue;
            }

            if ($moduleId === 'home') {
                // Use parent slug so WP replaces the auto-generated first submenu
                \add_submenu_page(
                    self::PARENT_SLUG,
                    $entry['menu']['label'],
                    $entry['menu']['label'],
                    $entry['capability'],
                    self::PARENT_SLUG,
                    $renderCallback
                );
                continue;
            }

            \add_submenu_page(
                self::PARENT_SLUG,
                $entry['menu']['label'],
                $entry['menu']['label'],
                $entry['capability'],
                self::PARENT_SLUG . '&module=' . $moduleId,
                $renderCallback
            );
        }
    }
}
