// useNewBookingPreload.ts — has the answers of New booking ready before the page asks.
//
// The page's code is in the bundle already; what a click waited for was the list of services. It is
// read once when the app is idle. A pointer or the focus on any way into New booking asks for the
// rest, and for services again when they are old: the press itself takes about 100ms, a hover longer.
// On the page itself a service tile (data-preload-service) asks for the people who do it.
import { useEffect } from 'react';
import { useQueryClient, type QueryClient } from '@tanstack/react-query';
import type { RestClient } from '@core/api/restClient';
import { employeesQuery } from '@core/queries/useEmployees';
import { locationsQuery } from '@core/queries/useLocations';
import { PICKABLE } from '@core/queries/pickable';
import { servicesQuery } from '@core/queries/useServices';
import { useCan } from '@web/capabilities/useCan';
import { useRestClient } from '@web/providers/RestClientProvider';
import { employeeLocationsQuery } from '@/features/bookings/employee-locations';

/** Links to the page (tab bar, overview) and the header buttons that open it. */
const ENTRIES = 'a[href*="module=bookings"][href*="view=new"], [data-action="create-booking"], [data-action="new-booking"]';
const IDLE_MS = 1500;

function loadServices(queries: QueryClient, client: RestClient) {
  void queries.prefetchQuery({ ...servicesQuery(client, PICKABLE), gcTime: Infinity });
}

export function useNewBookingPreload(): void {
  const queries = useQueryClient();
  const client = useRestClient();
  const canBook = useCan('minpin_manage_bookings');

  useEffect(() => {
    if (!canBook) return undefined;
    const idle = setTimeout(() => loadServices(queries, client), IDLE_MS);
    const onAim = (e: Event) => {
      if (!(e.target instanceof Element)) return;
      const serviceId = Number(e.target.closest<HTMLElement>('[data-preload-service]')?.dataset.preloadService ?? 0);
      if (serviceId > 0) void queries.prefetchQuery(employeesQuery(client, { service_id: serviceId, ...PICKABLE }));
      if (!e.target.closest(ENTRIES)) return;
      loadServices(queries, client);
      void queries.prefetchQuery(locationsQuery(client, PICKABLE));
      void queries.prefetchQuery(employeeLocationsQuery(client));
    };
    const events = ['pointerover', 'pointerdown', 'focusin'];
    events.forEach((name) => document.addEventListener(name, onAim, { passive: true }));
    return () => {
      clearTimeout(idle);
      events.forEach((name) => document.removeEventListener(name, onAim));
    };
  }, [canBook, client, queries]);
}
