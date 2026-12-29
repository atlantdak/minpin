// src/Frontend/AdminApp/core/routing/applyRoutePatch.ts
import type { AppRoute, AppRoutePatch } from './AppRoute';
import type { BootPayload } from '@core/types/boot-payload';

/**
 * Single source of truth for turning a navigation patch into a fully-resolved
 * route. Used by both RouterProvider.setRoute (history pushState) and buildHref
 * (anchor href) so the two can never disagree about a module's default view —
 * fixing the "view=list" split-brain where Link hrefs hardcoded `list` while
 * setRoute correctly resolved the registry default.
 *
 * Rule: on a module switch the view becomes the target module's registry
 * `defaultView` (falling back to `list` for unknown modules) and
 * tab/entityId/params reset; on the same module they are inherited from the
 * current route unless the patch overrides them.
 *
 * NOTE: distinct from `resolveRoute` (this directory), which is the PHP-parity
 * resolver that maps URL searchParams + capabilities to a RouteResolution.
 */
export function applyRoutePatch(
  current: AppRoute,
  patch: AppRoutePatch,
  registry: BootPayload['routing']['routeRegistry'],
): AppRoute {
  const nextModule = patch.module ?? current.module;
  const isModuleSwitch = nextModule !== current.module;
  const defaultView = isModuleSwitch
    ? (registry[nextModule]?.route.defaultView ?? 'list')
    : current.view;
  return {
    module: nextModule,
    view: patch.view ?? defaultView,
    tab: patch.tab !== undefined ? patch.tab : (isModuleSwitch ? null : current.tab),
    entityId: patch.entityId !== undefined ? patch.entityId : (isModuleSwitch ? null : current.entityId),
    params: patch.params !== undefined ? patch.params : (isModuleSwitch ? {} : current.params),
  };
}
