<?php
// src/WordPress/Admin/BaseAdminContributor.php
declare(strict_types=1);

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Messages for the log and for JSON answers, not HTML.

namespace MinPin\WordPress\Admin;

use MinPin\Core\Contracts\AdminContext;
use MinPin\Core\Contracts\AdminContributorInterface;

abstract class BaseAdminContributor implements AdminContributorInterface
{
    public function contributeRoutes(): array { return []; }
    public function contributeCapabilities(): array { return []; }
    public function contributeBootPayload(AdminContext $ctx): array { return []; }
    public function contributeAssetDeps(): array { return []; }

    /**
     * Runtime shape check for a single route registry entry.
     * Subclasses should call this from contributeRoutes() during dev.
     */
    protected function validateRouteEntry(array $entry): void
    {
        $required = ['module', 'capability', 'menu', 'route'];
        foreach ($required as $key) {
            if (!array_key_exists($key, $entry)) {
                throw new \LogicException("Route entry missing required key: {$key}");
            }
        }
        $menuRequired = ['label', 'icon', 'position'];
        foreach ($menuRequired as $key) {
            if (!array_key_exists($key, $entry['menu'])) {
                throw new \LogicException("Route entry menu missing required key: {$key}");
            }
        }
        $routeRequired = ['defaultView', 'supportedViews', 'supportedTabs', 'entityParam', 'aliases'];
        foreach ($routeRequired as $key) {
            if (!array_key_exists($key, $entry['route'])) {
                throw new \LogicException("Route entry route missing required key: {$key}");
            }
        }
    }
}
