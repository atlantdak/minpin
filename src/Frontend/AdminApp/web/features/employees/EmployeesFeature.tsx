// src/Frontend/AdminApp/web/features/employees/EmployeesFeature.tsx
import React from 'react';
import { useRoute } from '@web/router/RouterProvider';
import { EmployeesList } from './EmployeesList';
import { EmployeeForm } from './EmployeeForm';
import { RouteErrorState } from '@web/errors/RouteErrorState';

export function EmployeesFeature() {
  const route = useRoute();
  if (!route) return null;
  switch (route.view) {
    case 'list':
      return <EmployeesList />;
    case 'new':
      return <EmployeeForm />;
    case 'edit':
      return <EmployeeForm id={route.entityId != null ? String(route.entityId) : undefined} />;
    default:
      return <RouteErrorState resolution={{
        kind: 'unknown-view', module: 'employees', attemptedView: route.view,
        supportedViews: ['list', 'new', 'edit'],
      }} />;
  }
}
