// src/Frontend/AdminApp/core/routing/recoverResolution.ts
import type { RouteEntry, RouteResolution } from '../types/boot-payload';

/**
 * Consumer-side recovery for hard-loaded unsupported views.
 *
 * `resolveRoute` (the PHP-parity classifier) still reports `unknown-view`; this
 * maps an `unknown-view` on a KNOWN module to that module's `defaultView` so
 * stale bookmarks / open-in-new-tab / breadcrumbs land on the module instead of
 * a "View not found" screen. All other resolution kinds (resolved, forbidden,
 * unknown-module, or unknown-view on an unknown module) pass through untouched.
 */
export function recoverResolution(
  resolution: RouteResolution,
  registry: Record<string, RouteEntry>,
): RouteResolution {
  if (resolution.kind !== 'unknown-view') return resolution;
  const entry = registry[resolution.module];
  if (!entry) return resolution;
  return {
    kind: 'resolved',
    route: {
      module: resolution.module,
      view: entry.route.defaultView,
      tab: null,
      entityId: null,
      params: {},
    },
  };
}
