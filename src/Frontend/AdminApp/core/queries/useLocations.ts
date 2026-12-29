// src/Frontend/AdminApp/core/queries/useLocations.ts
//
// Canonical entity query hooks for Locations.
// Uses RestClient from @core/api/restClient — no @wordpress/* imports, no DOM.
//
import {
  useQuery,
  useMutation,
  useQueryClient,
} from '@tanstack/react-query';
import type { RestClient } from '@core/api/restClient';
import type { LocationEntity } from '@core/schemas/locations.schema';
import { LocationEntitySchema, toRequestPayload } from '@core/schemas/locations.schema';

const QUERY_KEY = 'locations';
const ENDPOINT = '/locations';

export interface LocationsPage {
  items: LocationEntity[];
  totalItems: number;
  totalPages: number;
}

function qs(params: Record<string, string | number | boolean | undefined>): string {
  const pairs: [string, string][] = [];
  for (const [k, v] of Object.entries(params)) {
    if (v === undefined || v === null || v === '') continue;
    pairs.push([k, String(v)]);
  }
  const s = new URLSearchParams(pairs).toString();
  return s ? '?' + s : '';
}

/** Shared by the hook and by a preload, so both mean the same cache entry. */
export function locationsQuery(client: RestClient, params: Record<string, string | number | boolean | undefined> = {}) {
  return {
    queryKey: [QUERY_KEY, params],
    queryFn: async (): Promise<LocationsPage> => {
      const res = await client.getWithHeaders<unknown[]>(`${ENDPOINT}${qs({ per_page: 100, ...params })}`);
      const items = res.data.map(raw => LocationEntitySchema.parse(raw));
      return { items, totalItems: res.totalItems, totalPages: res.totalPages };
    },
  };
}

export function useLocations(
  client: RestClient,
  params: Record<string, string | number | boolean | undefined> = {},
  /** The rows on the screen stay until the new page or search is answered. */
  { keepRows = false }: { keepRows?: boolean } = {},
) {
  return useQuery<LocationsPage>({
    ...locationsQuery(client, params),
    placeholderData: keepRows ? (rows) => rows : undefined,
  });
}

export function useLocation(client: RestClient, id: number | undefined) {
  return useQuery<LocationEntity>({
    queryKey: [QUERY_KEY, id],
    queryFn: async () => {
      const raw = await client.get<unknown>(`${ENDPOINT}/${id}?context=edit`);
      return LocationEntitySchema.parse(raw);
    },
    enabled: !!id,
  });
}

export function useCreateLocation(client: RestClient) {
  const qc = useQueryClient();
  return useMutation<LocationEntity, Error, Record<string, unknown>>({
    mutationFn: async (data) => {
      const raw = await client.post<unknown>(ENDPOINT, toRequestPayload(data));
      return LocationEntitySchema.parse(raw);
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: [QUERY_KEY] }),
  });
}

export function useUpdateLocation(client: RestClient) {
  const qc = useQueryClient();
  return useMutation<LocationEntity, Error, { id: number; data: Record<string, unknown> }>({
    mutationFn: async ({ id, data }) => {
      const raw = await client.put<unknown>(`${ENDPOINT}/${id}`, toRequestPayload(data));
      return LocationEntitySchema.parse(raw);
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: [QUERY_KEY] }),
  });
}

export interface DeleteLocationArgs { id: number; force?: boolean }

export function useDeleteLocation(client: RestClient) {
  const qc = useQueryClient();
  return useMutation<unknown, Error, number | DeleteLocationArgs>({
    mutationFn: (arg) => {
      const id = typeof arg === 'number' ? arg : arg.id;
      const force = typeof arg === 'number' ? false : !!arg.force;
      const path = force ? `${ENDPOINT}/${id}?force=true` : `${ENDPOINT}/${id}`;
      return client.delete(path);
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: [QUERY_KEY] }),
  });
}
