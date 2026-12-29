// src/Frontend/AdminApp/core/routing/resolveRoute.ts
import type { RouteEntry } from '../types/boot-payload';

/**
 * Pure resolver that implements the same rules as PHP RouteResolver.
 * Returns a serialized RouteResolution object (same shape the PHP side
 * emits). Tested against the shared parity fixture to guarantee rule match.
 *
 * NOTE: Unlike parseRoute, this does NOT use per-view Zod schemas —
 * parity with PHP is the whole point. Use parseRoute when you need
 * typed param extraction inside the web SPA.
 */
export function resolveRoute(
  search: URLSearchParams,
  registry: Record<string, RouteEntry>,
  capabilities: Record<string, boolean>,
): Record<string, unknown> {
  const moduleSlug = search.get('module') ?? 'home';

  // Alias resolution
  let moduleId: string | null = null;
  if (registry[moduleSlug]) {
    moduleId = moduleSlug;
  } else {
    for (const [id, entry] of Object.entries(registry)) {
      if (entry.route.aliases.includes(moduleSlug)) {
        moduleId = id;
        break;
      }
    }
  }
  if (!moduleId) {
    return { kind: 'unknown-module', attemptedSlug: moduleSlug };
  }

  const entry = registry[moduleId];

  // Capability check
  if (entry.capability && !capabilities[entry.capability]) {
    return {
      kind: 'forbidden',
      attemptedModule: moduleId,
      requiredCapability: entry.capability,
    };
  }

  // View check
  const view = search.get('view') ?? entry.route.defaultView;
  if (!entry.route.supportedViews.includes(view)) {
    return {
      kind: 'unknown-view',
      module: moduleId,
      attemptedView: view,
      supportedViews: entry.route.supportedViews,
    };
  }

  // Params
  const reserved = new Set(['page', 'module', 'view', 'tab', 'id']);
  const params: Record<string, string> = {};
  search.forEach((v, k) => { if (!reserved.has(k)) params[k] = v; });

  const tab = search.get('tab');
  const idRaw = search.get('id');
  const entityId = idRaw !== null ? Number.parseInt(idRaw, 10) : null;

  return {
    kind: 'resolved',
    route: {
      module: moduleId,
      view,
      tab,
      entityId: entityId,
      params,
    },
  };
}
