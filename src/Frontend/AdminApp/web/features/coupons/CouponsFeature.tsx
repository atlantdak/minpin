// src/Frontend/AdminApp/web/features/coupons/CouponsFeature.tsx
import React from 'react';
import { useRoute } from '@web/router/RouterProvider';
import { CouponsList } from './CouponsList';
import { CouponForm } from './CouponForm';
import { RouteErrorState } from '@web/errors/RouteErrorState';

export function CouponsFeature() {
  const route = useRoute();
  if (!route) return null;
  switch (route.view) {
    case 'list':
      return <CouponsList />;
    case 'new':
      return <CouponForm />;
    case 'edit':
      return <CouponForm id={route.entityId != null ? String(route.entityId) : undefined} />;
    default:
      return (
        <RouteErrorState
          resolution={{
            kind: 'unknown-view',
            module: 'coupons',
            attemptedView: route.view,
            supportedViews: ['list', 'new', 'edit'],
          }}
        />
      );
  }
}
