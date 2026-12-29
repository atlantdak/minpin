// src/Frontend/AdminApp/web/features/customers/CustomersFeature.tsx
import React from 'react';
import { useRoute } from '@web/router/RouterProvider';
import { CustomersList } from './CustomersList';
import { CustomerDetailView } from './CustomerDetailView';
import { RouteErrorState } from '@web/errors/RouteErrorState';

export function CustomersFeature() {
  const route = useRoute();
  if (!route) return null;
  switch (route.view) {
    case 'list':
      return <CustomersList />;
    case 'detail':
      return route.entityId ? (
        <CustomerDetailView customerId={route.entityId} />
      ) : (
        <CustomersList />
      );
    default:
      return (
        <RouteErrorState
          resolution={{
            kind: 'unknown-view',
            module: 'customers',
            attemptedView: route.view,
            supportedViews: ['list', 'detail'],
          }}
        />
      );
  }
}
