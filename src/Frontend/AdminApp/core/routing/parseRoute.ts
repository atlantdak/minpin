// src/Frontend/AdminApp/core/routing/parseRoute.ts
import type { ZodSchema } from 'zod';
import type { AppRoute } from './AppRoute';
import type { ViewSchemaMap } from './ViewSchemaMap';
import type { RouteEntry } from '../types/boot-payload';

const RESERVED = new Set(['page', 'module', 'view', 'tab', 'id']);

export class ParseError extends Error {
  constructor(
    message: string,
    public readonly reason: 'unknown-module' | 'unknown-view' | 'invalid-params',
    public readonly details?: Record<string, unknown>,
  ) {
    super(`ParseError(${reason}): ${message}`);
    this.name = 'ParseError';
  }
}

function resolveAlias(slug: string, registry: Record<string, RouteEntry>): string | null {
  if (registry[slug]) return slug;
  for (const [moduleId, entry] of Object.entries(registry)) {
    if (entry.route.aliases.includes(slug)) return moduleId;
  }
  return null;
}

export function parseRoute(
  search: URLSearchParams,
  registry: Record<string, RouteEntry>,
  schemas: ViewSchemaMap,
): AppRoute {
  const moduleSlug = search.get('module') ?? 'home';
  const moduleId = resolveAlias(moduleSlug, registry);
  if (!moduleId) {
    throw new ParseError(`Unknown module: ${moduleSlug}`, 'unknown-module', { attemptedSlug: moduleSlug });
  }

  const entry = registry[moduleId];
  // Unsupported view on a known module → recover to the module default (mirrors
  // applyRoutePatch + recoverResolution). Hard-loaded stale bookmarks / popstate
  // must not crash. Invalid *params* still throw below (data corruption).
  const requestedView = search.get('view');
  const view = requestedView && entry.route.supportedViews.includes(requestedView)
    ? requestedView
    : entry.route.defaultView;

  // Validate params against view schema
  const paramsSchema: ZodSchema | undefined = schemas[moduleId]?.[view]?.params;
  const rawParams: Record<string, string> = {};
  search.forEach((v, k) => { if (!RESERVED.has(k)) rawParams[k] = v; });

  let validated: Record<string, string> = {};
  if (paramsSchema) {
    const parsed = paramsSchema.safeParse(rawParams);
    if (!parsed.success) {
      throw new ParseError(
        `Invalid params for ${moduleId}/${view}`,
        'invalid-params',
        { module: moduleId, view, errors: parsed.error.flatten() }
      );
    }
    // Keep only keys that survived validation
    const result = parsed.data as Record<string, unknown>;
    for (const k of Object.keys(result)) {
      if (result[k] !== undefined) validated[k] = String(result[k]);
    }
  }

  const tab = search.get('tab');
  const idRaw = search.get('id');
  const entityId = idRaw !== null ? Number.parseInt(idRaw, 10) || null : null;

  return {
    module: moduleId,
    view,
    tab: tab,
    entityId,
    params: validated,
  };
}
