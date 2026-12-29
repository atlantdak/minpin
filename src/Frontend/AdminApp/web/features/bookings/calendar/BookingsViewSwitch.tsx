// BookingsViewSwitch.tsx — the bookings as a list or as a calendar. The filters both understand go along.
import React from 'react';
import { __ } from '@wordpress/i18n';
import { Segmented } from '@web/components/ui/Segmented';
import { useRoute, useSetRoute } from '@web/router/RouterProvider';
import { useDirtyNavigation } from '@web/providers/DirtyNavigationContext';

const SHARED = ['employee_id', 'location_id', 'service_id', 'status'];

export function BookingsViewSwitch({ value }: { value: 'list' | 'calendar' }) {
  const params = useRoute()?.params ?? {};
  const setRoute = useSetRoute();
  const { requestNavigation } = useDirtyNavigation();
  return (
    <Segmented
      ariaLabel={__('Show bookings as', 'minpin')}
      value={value}
      options={[{ id: 'list', label: __('List', 'minpin') }, { id: 'calendar', label: __('Calendar', 'minpin') }]}
      onChange={(view) => {
        if (view === value) return;
        requestNavigation(() => setRoute({
          view,
          entityId: null,
          params: Object.fromEntries(Object.entries(params).filter(([key]) => SHARED.includes(key))),
        }));
      }}
    />
  );
}
