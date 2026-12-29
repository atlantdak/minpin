import type { ZodSchema } from 'zod';
import type { BootPayload } from '@core/types/boot-payload';
import type { ViewSchemaMap } from '@core/routing/ViewSchemaMap';
import type { FeatureDescriptor } from '@web/features/FeatureDescriptor';
import { createApiClient, type ApiClient } from '@core/api/apiClient';
import { createSession } from '@core/api/session';
import { createRestClient, type RestClient } from '@core/api/restClient';
import { BootValidationError } from './BootValidationError';

export interface Runtime {
  boot: BootPayload;
  apiClient: ApiClient;
  restClient: RestClient;
  routeRegistry: BootPayload['routing']['routeRegistry'];
  descriptors: Record<string, FeatureDescriptor<any>>;
  viewSchemaMap: ViewSchemaMap;
}

export function createRuntime(
  boot: BootPayload,
  descriptors: Record<string, FeatureDescriptor<any>>,
): Runtime {
  const registryModules = new Set(Object.keys(boot.routing.routeRegistry));
  const descriptorModules = new Set(Object.keys(descriptors));

  const missingInJs: string[] = [];
  for (const m of registryModules) {
    if (!descriptorModules.has(m)) missingInJs.push(m);
  }
  const missingInPhp: string[] = [];
  for (const m of descriptorModules) {
    if (!registryModules.has(m)) missingInPhp.push(m);
  }
  if (missingInJs.length > 0 || missingInPhp.length > 0) {
    throw new BootValidationError(missingInJs, missingInPhp);
  }

  // View cross-check: PHP supportedViews vs JS descriptor.views keys
  const viewMismatches: Array<{ module: string; missingInJs: string[]; missingInPhp: string[] }> = [];
  for (const moduleId of registryModules) {
    const phpViews = new Set(boot.routing.routeRegistry[moduleId].route.supportedViews as string[]);
    const jsViews = new Set(Object.keys(descriptors[moduleId].views as Record<string, unknown>));

    const viewsMissingInJs: string[] = [];
    for (const v of phpViews) {
      if (!jsViews.has(v)) viewsMissingInJs.push(v);
    }
    const viewsMissingInPhp: string[] = [];
    for (const v of jsViews) {
      if (!phpViews.has(v)) viewsMissingInPhp.push(v);
    }
    if (viewsMissingInJs.length > 0 || viewsMissingInPhp.length > 0) {
      viewMismatches.push({ module: moduleId, missingInJs: viewsMissingInJs, missingInPhp: viewsMissingInPhp });
    }
  }
  if (viewMismatches.length > 0) {
    throw new BootValidationError([], [], viewMismatches);
  }

  // Derive ViewSchemaMap from descriptors (strip component, keep schemas)
  const viewSchemaMap: ViewSchemaMap = {};
  for (const [moduleId, d] of Object.entries(descriptors)) {
    viewSchemaMap[moduleId] = {};
    for (const [viewId, view] of Object.entries(d.views as Record<string, { params: ZodSchema }>)) {
      viewSchemaMap[moduleId][viewId] = { params: view.params };
    }
  }

  const session = createSession(boot.env.nonce, boot.viewer.currentUser.id, boot.env.nonceUrl);
  const apiClient = createApiClient({
    restRoot: boot.env.restRoot,
    nonce: boot.env.nonce,
    fetch: session.fetch,
  });

  const restClient = createRestClient({
    restRoot: boot.env.restRoot,
    nonce: boot.env.nonce,
    fetch: session.fetch,
    currentNonce: session.nonce,
    userLocale: true,
  });

  return {
    boot,
    apiClient,
    restClient,
    routeRegistry: boot.routing.routeRegistry,
    descriptors,
    viewSchemaMap,
  };
}
