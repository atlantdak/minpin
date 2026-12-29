// src/Frontend/AdminApp/web/features/services/ServicesFeature.tsx
import React from 'react';
import { useRoute } from '@web/router/RouterProvider';
import { ServicesList } from './ServicesList';
import { ServiceForm } from './ServiceForm';
import { RouteErrorState } from '@web/errors/RouteErrorState';

export function ServicesFeature() {
  const route = useRoute();
  if (!route) return null;
  switch (route.view) {
    case 'list':
      return <ServicesList />;
    case 'new':
      return <ServiceForm />;
    case 'edit':
      return <ServiceForm id={route.entityId != null ? String(route.entityId) : undefined} />;
    default:
      return <RouteErrorState resolution={{
        kind: 'unknown-view', module: 'services', attemptedView: route.view,
        supportedViews: ['list', 'new', 'edit'],
      }} />;
  }
}
