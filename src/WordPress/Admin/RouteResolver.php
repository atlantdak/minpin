<?php
// src/WordPress/Admin/RouteResolver.php
declare(strict_types=1);

namespace MinPin\WordPress\Admin;

final class RouteResolver
{
    /**
     * @param array<string, bool> $capabilities Map of cap => allowed
     */
    public function __construct(
        private readonly RouteRegistry $registry,
        private readonly array $capabilities,
    ) {}

    /**
     * Resolve $_GET-style input to a RouteResolution.
     * Reserved keys stripped from params: page, module, view, tab, id.
     *
     * @param array<string, scalar> $query
     */
    public function resolve(array $query): RouteResolution
    {
        // 1. No module → fall back to 'home'
        $moduleSlug = isset($query['module']) ? (string) $query['module'] : 'home';

        // 2. Resolve alias → canonical module id
        $moduleId = $this->registry->resolveAlias($moduleSlug);
        if ($moduleId === null) {
            return new UnknownModuleRoute(attemptedSlug: $moduleSlug);
        }

        // 3. Capability check
        $entry = $this->registry->get($moduleId);
        $cap = $entry['capability'];
        if (!($this->capabilities[$cap] ?? false)) {
            return new ForbiddenRoute(attemptedModule: $moduleId, requiredCapability: $cap);
        }

        // 4. Resolve view (default from registry if omitted)
        $defaultView = $entry['route']['defaultView'];
        $supportedViews = $entry['route']['supportedViews'];
        $view = isset($query['view']) ? (string) $query['view'] : $defaultView;

        if (!in_array($view, $supportedViews, true)) {
            return new UnknownViewRoute(
                module: $moduleId,
                attemptedView: $view,
                supportedViews: $supportedViews,
            );
        }

        // 5. Extract tab + entityId + extra params
        $tab = isset($query['tab']) ? (string) $query['tab'] : null;
        $entityId = isset($query['id']) ? (int) $query['id'] : null;

        $reserved = ['page', 'module', 'view', 'tab', 'id'];
        $params = [];
        foreach ($query as $key => $value) {
            if (!in_array((string) $key, $reserved, true)) {
                $params[(string) $key] = (string) $value;
            }
        }

        return new ResolvedRoute(new AppRoute(
            module: $moduleId,
            view: $view,
            tab: $tab,
            entityId: $entityId,
            params: $params,
        ));
    }
}
