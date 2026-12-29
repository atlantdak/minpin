import React from 'react';
import { useRoute } from '@web/router/RouterProvider';
import { RouteErrorState } from '@web/errors/RouteErrorState';
import { PaymentsPage } from './PaymentsPage';

export function PaymentsFeature() {
  const route = useRoute();
  if (!route) return null;
  if (route.view === 'list') return <PaymentsPage />;
  return (
    <RouteErrorState
      resolution={{ kind: 'unknown-view', module: 'payments', attemptedView: route.view, supportedViews: ['list'] }}
    />
  );
}
