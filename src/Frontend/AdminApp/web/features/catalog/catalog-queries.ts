// Names behind the ids in the catalog lists: one request per collection for the whole page,
// shared through the query cache, never one per row.
import { useRestClient } from '@web/providers/RestClientProvider';
import { useServices } from '@core/queries/useServices';
import { useEmployees } from '@core/queries/useEmployees';
import { useLocations } from '@core/queries/useLocations';

export { useEmployeeLocations } from '@/features/bookings/employee-locations';

export interface NamedItem { id: number; name: string; status_enum: string }
export type NameOf = (id: number) => string | undefined;

const lookup = (items: NamedItem[] | undefined): NameOf => {
  const names = new Map(items?.map((i) => [i.id, i.name]));
  return (id) => names.get(id);
};

export function useServiceNames(): NameOf {
  return lookup(useServices(useRestClient()).data?.items);
}

export function useLocationNames(): NameOf {
  return lookup(useLocations(useRestClient()).data?.items);
}

export function usePeople(): { people: NamedItem[]; nameOf: NameOf; isLoading: boolean; isError: boolean } {
  const { data, isLoading, isError } = useEmployees(useRestClient());
  return { people: data?.items ?? [], nameOf: lookup(data?.items), isLoading, isError };
}

/** Names for ids, in order; an id that is not in the loaded list is left out. */
export const namesFor = (ids: readonly number[], nameOf: NameOf): string[] =>
  ids.map(nameOf).filter((name): name is string => !!name);
