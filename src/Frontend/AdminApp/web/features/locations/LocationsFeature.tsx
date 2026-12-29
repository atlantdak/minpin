// src/Frontend/AdminApp/web/features/locations/LocationsFeature.tsx
import React from 'react';
import { useRoute } from '@web/router/RouterProvider';
import { LocationsList } from './LocationsList';
import { LocationForm } from './LocationForm';
import { RouteErrorState } from '@web/errors/RouteErrorState';

export function LocationsFeature() {
  const route = useRoute();
  if (!route) return null;
  switch (route.view) {
    case 'list':
      return <LocationsList />;
    case 'new':
      return <LocationForm />;
    case 'edit':
      return <LocationForm id={route.entityId != null ? String(route.entityId) : undefined} />;
    default:
      return <RouteErrorState resolution={{
        kind: 'unknown-view', module: 'locations', attemptedView: route.view,
        supportedViews: ['list', 'new', 'edit'],
      }} />;
  }
}
