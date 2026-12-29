// src/Frontend/AdminApp/web/features/activity/ActivityFeature.tsx
import React from 'react';
import { useRoute } from '@web/router/RouterProvider';
import { ActivityPage } from './ActivityPage';
import { RouteErrorState } from '@web/errors/RouteErrorState';

export function ActivityFeature() {
  const route = useRoute();
  if (!route) return null;
  switch (route.view) {
    case 'list':
      return <ActivityPage />;
    default:
      return (
        <RouteErrorState
          resolution={{
            kind: 'unknown-view',
            module: 'activity',
            attemptedView: route.view,
            supportedViews: ['list'],
          }}
        />
      );
  }
}
