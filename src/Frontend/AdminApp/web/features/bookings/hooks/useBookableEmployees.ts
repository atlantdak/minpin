// useBookableEmployees.ts — the people of a service the viewer may book.
//
// The public list names everyone who does the service. A scoped viewer (an employee, a branch
// manager) is refused for anyone outside their scope, so for them it is narrowed to the records the
// server lets them edit: their own, or their branch's.
import { useMemo } from 'react';
import type { EmployeeEntity } from '@core/schemas/employees.schema';
import { PICKABLE } from '@core/queries/pickable';
import type { ServiceEntity } from '@core/schemas/services.schema';
import { useEmployees } from '@web/features/employees/employee-queries';
import { useOptionalBootPayload } from '@web/providers/BootProvider';

export function useBookableEmployees(serviceId: number): {
  /** undefined while loading. */
  items: EmployeeEntity[] | undefined;
  /** The service has people, but none this viewer may book. */
  outOfReach: boolean;
} {
  const viewer = useOptionalBootPayload()?.viewer;
  const scoped = viewer !== undefined && viewer.scoped !== false;
  const everyone = { service_id: serviceId, ...PICKABLE };
  const service = useEmployees(everyone).data?.items;
  // The same request for everyone else: it is answered from the cache.
  const mine = useEmployees(scoped ? { context: 'edit', ...PICKABLE } : everyone).data?.items;

  return useMemo(() => {
    if (!service || !mine) return { items: undefined, outOfReach: false };
    const items = scoped ? service.filter((e) => mine.some((m) => m.id === e.id)) : service;
    return { items, outOfReach: service.length > 0 && items.length === 0 };
  }, [service, mine, scoped]);
}

/** The services the viewer may book: for a scoped one, those their own people do. */
export function useBookableServices(services: ServiceEntity[]): ServiceEntity[] {
  const viewer = useOptionalBootPayload()?.viewer;
  const scoped = viewer !== undefined && viewer.scoped !== false;
  const mine = useEmployees({ context: 'edit', ...PICKABLE }, { enabled: scoped }).data?.items;

  return useMemo(() => {
    const done = new Set((scoped && mine ? mine : []).flatMap((e) => e.services ?? []));
    return done.size > 0 ? services.filter((s) => done.has(s.id)) : services;
  }, [services, mine, scoped]);
}
