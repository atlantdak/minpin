// src/Frontend/AdminApp/web/shell/ModuleRouter.tsx
import React, { useRef } from 'react';
import { useBootPayload } from '@web/providers/BootProvider';
import { useRoute, useRouteError } from '@web/router/RouterProvider';
import { RouteErrorState } from '@web/errors/RouteErrorState';
import { useDocumentTitle } from '@web/router/documentTitle';
import { recoverResolution } from '@core/routing/recoverResolution';
import type { FeatureDescriptor } from '@web/features/FeatureDescriptor';

/**
 * Modules that set a more specific tab title themselves (Settings names the open
 * section). The shell stays out of their way: a parent's effect runs after its
 * child's in the same commit, so writing here as well would overwrite theirs.
 */
const MODULES_WITH_OWN_TITLE = new Set(['settings']);

interface Props {
  descriptors: Record<string, FeatureDescriptor<any>>;
}

export function ModuleRouter({ descriptors }: Props) {
  const boot = useBootPayload();
  const route = useRoute();
  const routeError = useRouteError();
  // Browser tab title: the module's menu label ("Bookings ‹ Site — WordPress").
  const titleEntry = route ? boot.routing.routeRegistry[route.module] : undefined;
  useDocumentTitle(route && !MODULES_WITH_OWN_TITLE.has(route.module) ? titleEntry?.menu.label : null);

  const firstRenderRef = useRef(true);
  const isFirstRender = firstRenderRef.current;
  firstRenderRef.current = false;

  // popstate parse error — show error state
  if (routeError) {
    return <RouteErrorState resolution={{ kind: 'unknown-module', attemptedSlug: routeError.detail ?? routeError.kind }} />;
  }

  // First render: trust PHP resolution, but recover unsupported views gracefully
  // (stale bookmark / open-in-new-tab of e.g. ?module=home&view=list).
  const recovered = recoverResolution(boot.routing.resolution, boot.routing.routeRegistry);
  if (isFirstRender && recovered.kind !== 'resolved') {
    return <RouteErrorState resolution={recovered} />;
  }

  // Subsequent: re-check rules locally
  if (!route) return null;
  const entry = boot.routing.routeRegistry[route.module];
  if (!entry) {
    return <RouteErrorState resolution={{ kind: 'unknown-module', attemptedSlug: route.module }} />;
  }
  if (entry.capability && !boot.viewer.capabilities[entry.capability]) {
    return <RouteErrorState resolution={{
      kind: 'forbidden',
      attemptedModule: route.module,
      requiredCapability: entry.capability,
    }} />;
  }

  const descriptor = descriptors[route.module];
  if (!descriptor) {
    // Should have been caught by createRuntime cross-check, but safe fallback
    return <RouteErrorState resolution={{ kind: 'unknown-module', attemptedSlug: route.module }} />;
  }
  if (route.view && !descriptor.views[route.view]) {
    return <RouteErrorState resolution={{
      kind: 'unknown-view',
      module: route.module,
      attemptedView: route.view,
      supportedViews: Object.keys(descriptor.views),
    }} />;
  }

  const ViewComponent = descriptor.component;
  return <ViewComponent />;
}
