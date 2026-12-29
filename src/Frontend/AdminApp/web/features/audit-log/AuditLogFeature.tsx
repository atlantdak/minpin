import React from 'react';
import { useRoute } from '@web/router/RouterProvider';
import { RouteErrorState } from '@web/errors/RouteErrorState';
import { AuditLogPage } from './AuditLogPage';

export function AuditLogFeature() {
  const route = useRoute();
  if (!route) return null;
  if (route.view === 'list') return <AuditLogPage />;
  return (
    <RouteErrorState
      resolution={{ kind: 'unknown-view', module: 'audit-log', attemptedView: route.view, supportedViews: ['list'] }}
    />
  );
}
