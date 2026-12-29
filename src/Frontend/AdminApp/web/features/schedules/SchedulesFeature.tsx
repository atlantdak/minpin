// src/Frontend/AdminApp/web/features/schedules/SchedulesFeature.tsx
import React from 'react';
import { __ } from '@wordpress/i18n';
import { Page } from '@web/components/layout/Page';
import { useRoute, useSetRoute } from '@web/router/RouterProvider';
import { ScheduleEditor } from './ScheduleEditor';

export function SchedulesFeature() {
  const asked = Number(useRoute()?.params.employee) || null;
  const setRoute = useSetRoute();
  return (
    <Page
      title={__('Schedules', 'minpin')}
      subtitle={__('The usual week, days off and special hours of every employee', 'minpin')}
      breadcrumbs={[{ label: __('Overview', 'minpin'), to: { module: 'home' } }, { label: __('Schedules', 'minpin') }]}
    >
      <ScheduleEditor
        initialEmployeeId={asked}
        // In the address, so a reload or a shared link opens the same person.
        onEmployeeChange={(id) => setRoute({ params: { employee: String(id) } }, { replace: true })}
      />
    </Page>
  );
}
