// employee-locations.ts — where each employee works, for narrowing booking pickers.
//
// Consumes GET /minpin/v1/employee-locations (EmployeeLocationsController): one row per
// published employee with the location ids their weekly and upcoming schedule rows name. The real
// employee↔location relation lives in schedule rows, not on the employee record, so
// without this map an admin can pick an employee and a location they never work at
// and land on "no free times" with no explanation.
//
// Same convention as the public booking form (AppointmentForm.jsx): an employee with
// no location-bound schedule rows, or missing from the map, is unrestricted.

import { useQuery } from '@tanstack/react-query';
import { z } from 'zod';
import type { RestClient } from '@core/api/restClient';
import { useRestClient } from '@web/providers/RestClientProvider';

export const EMPLOYEE_LOCATIONS_KEY = 'employee-locations';

const RowSchema = z.object({
  employee_id: z.number().int(),
  location_ids: z.array(z.number().int()),
});

export type EmployeeLocationMap = ReadonlyMap<number, readonly number[]>;

export function toEmployeeLocationMap(rows: unknown): EmployeeLocationMap {
  const parsed = z.array(RowSchema).parse(rows);
  return new Map(parsed.map((row) => [row.employee_id, row.location_ids]));
}

export function employeeLocationsQuery(client: RestClient) {
  return {
    queryKey: [EMPLOYEE_LOCATIONS_KEY],
    queryFn: async () => toEmployeeLocationMap(await client.get<unknown>('/employee-locations')),
  };
}

export function useEmployeeLocations() {
  return useQuery<EmployeeLocationMap>(employeeLocationsQuery(useRestClient()));
}

/** The locations `employeeId` works at; every location while no employee (or no map) is known. */
export function locationsForEmployee<T extends { id: number }>(
  locations: readonly T[],
  map: EmployeeLocationMap | undefined,
  employeeId: number | null | undefined,
): T[] {
  if (!employeeId || !map) return [...locations];
  const ids = map.get(employeeId);
  if (!ids || ids.length === 0) return [...locations];
  return locations.filter((location) => ids.includes(location.id));
}

/** The employees who work at `locationId`, plus unrestricted ones; everyone while no location is known. */
export function employeesAtLocation<T extends { id: number }>(
  employees: readonly T[],
  map: EmployeeLocationMap | undefined,
  locationId: number | null | undefined,
): T[] {
  if (!locationId || !map) return [...employees];
  return employees.filter((employee) => {
    const ids = map.get(employee.id);
    return !ids || ids.length === 0 || ids.includes(locationId);
  });
}

/** Whether an employee and a location can go together (either one unset counts as compatible). */
export function worksAt(
  map: EmployeeLocationMap | undefined,
  employeeId: number | null | undefined,
  locationId: number | null | undefined,
): boolean {
  if (!employeeId || !locationId || !map) return true;
  const ids = map.get(employeeId);
  return !ids || ids.length === 0 || ids.includes(locationId);
}
