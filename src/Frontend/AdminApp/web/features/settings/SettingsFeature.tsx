// src/Frontend/AdminApp/web/features/settings/SettingsFeature.tsx
import React from 'react';
import { useRoute } from '@web/router/RouterProvider';
import { SettingsScreen } from './SettingsScreen';
import { RouteErrorState } from '@web/errors/RouteErrorState';

export function SettingsFeature() {
  const route = useRoute();
  if (!route) return null;
  switch (route.view) {
    case 'list':
      return <SettingsScreen />;
    default:
      return (
        <RouteErrorState
          resolution={{
            kind: 'unknown-view',
            module: 'settings',
            attemptedView: route.view,
            supportedViews: ['list'],
          }}
        />
      );
  }
}
