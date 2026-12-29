// src/Frontend/AdminApp/web/router/RouterProvider.tsx
import React, { createContext, useContext, useEffect, useRef, useState, useCallback } from 'react';
import type { AppRoute, AppRoutePatch } from '@core/routing/AppRoute';
import type { ViewSchemaMap } from '@core/routing/ViewSchemaMap';
import type { BootPayload } from '@core/types/boot-payload';
import { parseRoute } from '@core/routing/parseRoute';
import { serializeRoute } from '@core/routing/serializeRoute';
import { applyRoutePatch } from '@core/routing/applyRoutePatch';
import { leaveGuard } from './leaveGuard';

export interface RouteError {
  kind: string;
  detail?: string;
}

interface RouterContextValue {
  route: AppRoute | null;
  routeError: RouteError | null;
  setRoute: (patch: AppRoutePatch, opts?: { replace?: boolean }) => void;
  buildHref: (patch: AppRoutePatch) => string;
}

const sameSearch = (a: URLSearchParams, b: URLSearchParams): boolean => {
  const norm = (sp: URLSearchParams) => [...sp.entries()].sort().map(([k, v]) => `${k}=${v}`).join('&');
  return norm(a) === norm(b);
};

const RouterContext = createContext<RouterContextValue | null>(null);

interface RouterProviderProps {
  registry: BootPayload['routing']['routeRegistry'];
  schemas: ViewSchemaMap;
  initialRoute: AppRoute;
  /** Without a `page` parameter in it, addresses of the app have none either. */
  appBaseUrl?: string;
  children: React.ReactNode;
}

export function RouterProvider({ registry, schemas, initialRoute, appBaseUrl, children }: RouterProviderProps) {
  const hasPageParam = appBaseUrl === undefined || /[?&]page=/.test(appBaseUrl);
  const searchOf = useCallback((target: AppRoute): URLSearchParams => {
    const search = serializeRoute(target);
    if (!hasPageParam) search.delete('page');
    return search;
  }, [hasPageParam]);
  const [route, setRouteState] = useState<AppRoute | null>(initialRoute);
  const [routeError, setRouteError] = useState<RouteError | null>(null);

  const setRoute = useCallback((patch: AppRoutePatch, opts: { replace?: boolean } = {}) => {
    const current = route ?? { module: 'home', view: 'overview', tab: null, entityId: null, params: {} };
    const next = applyRoutePatch(current, patch, registry);

    const search = searchOf(next);
    const url = `${window.location.pathname}?${search.toString()}`;

    if (opts.replace) {
      window.history.replaceState(null, '', url);
    } else {
      window.history.pushState(null, '', url);
    }
    setRouteError(null);
    setRouteState(next);
  }, [route, registry, searchOf]);

  const buildHref = useCallback((patch: AppRoutePatch): string => {
    const current = route ?? { module: 'home', view: 'overview', tab: null, entityId: null, params: {} };
    const next = applyRoutePatch(current, patch, registry);
    return `${window.location.pathname}?${searchOf(next).toString()}`;
  }, [route, registry, searchOf]);

  // A1: clean a recovered/stale URL (e.g. ?view=list on home recovered to
  // overview) so the address bar and a refresh match the rendered route.
  // Runs once on mount; later navigation manages the URL via setRoute.
  const didCleanRef = useRef(false);
  useEffect(() => {
    if (didCleanRef.current || !route) return;
    didCleanRef.current = true;
    const want = searchOf(route);
    const have = new URLSearchParams(window.location.search);
    if (!sameSearch(want, have)) {
      window.history.replaceState(null, '', `${window.location.pathname}?${want.toString()}`);
    }
  }, [route, searchOf]);

  const isAllowedRef = useRef(false);

  useEffect(() => {
    const onPop = () => {
      const isAllowed = isAllowedRef.current;
      isAllowedRef.current = false;
      const guard = leaveGuard.current;
      const here = route && searchOf(route);
      if (!isAllowed && guard && here && !sameSearch(here, new URLSearchParams(window.location.search))) {
        // The browser has already gone back: return, ask, and go again when the answer is yes.
        window.history.pushState(null, '', `${window.location.pathname}?${here.toString()}`);
        guard(() => {
          isAllowedRef.current = true;
          window.history.back();
        });
        return;
      }
      try {
        const reparsed = parseRoute(
          new URLSearchParams(window.location.search),
          registry, schemas
        );
        setRouteState(reparsed);
      } catch (e) {
        const err = e instanceof Error ? e : new Error(String(e));
        console.warn('RouterProvider: popstate parse failed', err);
        setRouteError({ kind: 'parse-error', detail: err.message });
        setRouteState(null);
      }
    };
    window.addEventListener('popstate', onPop);
    return () => window.removeEventListener('popstate', onPop);
  }, [registry, schemas, route, searchOf]);

  return (
    <RouterContext.Provider value={{ route, routeError, setRoute, buildHref }}>
      {children}
    </RouterContext.Provider>
  );
}

export function useRoute(): AppRoute | null {
  const ctx = useContext(RouterContext);
  if (!ctx) throw new Error('useRoute must be used within RouterProvider');
  return ctx.route;
}

export function useRouteError(): RouteError | null {
  const ctx = useContext(RouterContext);
  if (!ctx) throw new Error('useRouteError must be used within RouterProvider');
  return ctx.routeError;
}

export function useSetRoute(): RouterContextValue['setRoute'] {
  const ctx = useContext(RouterContext);
  if (!ctx) throw new Error('useSetRoute must be used within RouterProvider');
  return ctx.setRoute;
}

export function useBuildHref(): RouterContextValue['buildHref'] {
  const ctx = useContext(RouterContext);
  if (!ctx) throw new Error('useBuildHref must be used within RouterProvider');
  return ctx.buildHref;
}
