// src/Frontend/AdminApp/web/features/bookings/BookingsFeature.tsx
import React from 'react';
import { useRoute } from '@web/router/RouterProvider';
import { RouteErrorState } from '@web/errors/RouteErrorState';
import { useCan } from '@web/capabilities/useCan';
import { BookingsListPage } from './BookingsListPage';
import { BookingNewView } from './BookingNewView';
import { BookingDetailView } from './BookingDetailView';
import { CalendarPage } from './calendar/CalendarPage';
import { isDay } from './calendar/calendarDates';

// The dirty-navigation guard provider is hoisted to AppShell (so it spans the
// sidebar/header too); these views just register their guard on it.
export function BookingsFeature() {
  const route = useRoute();
  const canManage = useCan('minpin_manage_bookings');
  if (!route) return null;
  // Opened from the calendar: the way back leads there, to the same day and filters.
  const { from, time, with: employee, ...params } = route.params ?? {};
  const fromCalendar = from === 'calendar';
  switch (route.view) {
    case 'list':
      return <BookingsListPage />;
    case 'calendar':
      return <CalendarPage />;
    case 'detail':
      return route.entityId ? (
        <BookingDetailView
          bookingId={route.entityId}
          returnView={fromCalendar ? 'calendar' : 'list'}
          returnParams={fromCalendar ? params : route.params ?? {}}
        />
      ) : (
        <BookingsListPage />
      );
    case 'new':
      // The module opens with a read capability; creating a booking needs its own.
      return canManage ? (
        <BookingNewView
          customerId={Number(params.customer_id) || undefined}
          back={fromCalendar ? { view: 'calendar', entityId: null, params } : undefined}
          wish={fromCalendar && isDay(params.date) ? {
            date: params.date,
            time: /^([01]\d|2[0-3]):[0-5]\d$/.test(time ?? '') ? time : undefined,
            employeeId: Number(employee) || undefined,
          } : undefined}
        />
      ) : (
        <RouteErrorState
          resolution={{ kind: 'forbidden', attemptedModule: 'bookings', requiredCapability: 'minpin_manage_bookings' }}
        />
      );
    default:
      return (
        <RouteErrorState
          resolution={{
            kind: 'unknown-view',
            module: 'bookings',
            attemptedView: route.view,
            supportedViews: ['list', 'calendar', 'detail', 'new'],
          }}
        />
      );
  }
}
