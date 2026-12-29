// src/Frontend/AdminApp/core/routing/serializeRoute.ts
import type { AppRoute } from './AppRoute';

// Mirrors parseRoute.ts. A user-supplied `params.page = '1'` (e.g. from a
// list pagination control) must never overwrite the canonical `page=minpin`
// WordPress admin slug — otherwise the next page load hits WP's permission
// check for slug "1" and renders "Sorry, you are not allowed to access this
// page." Same hazard for module/view/tab/id, so all five are filtered out
// of the param projection.
const RESERVED_PARAM_KEYS = new Set(['page', 'module', 'view', 'tab', 'id']);

export function serializeRoute(route: AppRoute): URLSearchParams {
  const sp = new URLSearchParams();
  sp.set('page', 'minpin');
  sp.set('module', route.module);
  sp.set('view', route.view);
  if (route.tab) sp.set('tab', route.tab);
  if (route.entityId !== null && route.entityId !== undefined) sp.set('id', String(route.entityId));
  for (const [k, v] of Object.entries(route.params)) {
    if (RESERVED_PARAM_KEYS.has(k)) continue;
    if (v !== undefined && v !== '') sp.set(k, v);
  }
  return sp;
}
