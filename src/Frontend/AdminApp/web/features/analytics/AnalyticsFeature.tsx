import React from 'react';
import { useRoute } from '@web/router/RouterProvider';
import { RouteErrorState } from '@web/errors/RouteErrorState';
import { AnalyticsPage } from './AnalyticsPage';

export function AnalyticsFeature() {
  const route = useRoute();
  if (!route) return null;
  if (route.view === 'report') return <AnalyticsPage />;
  return (
    <RouteErrorState
      resolution={{ kind: 'unknown-view', module: 'analytics', attemptedView: route.view, supportedViews: ['report'] }}
    />
  );
}
