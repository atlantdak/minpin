// src/Frontend/AdminApp/core/queries/useServices.ts
//
// Canonical entity query hooks for Services.
// Uses RestClient from @core/api/restClient — no @wordpress/* imports, no DOM.
//
import {
  useQuery,
  useMutation,
  useQueryClient,
  type QueryClient,
} from '@tanstack/react-query';
import { SERVICE_CATEGORIES_KEY } from './useServiceCategories';
import type { RestClient } from '@core/api/restClient';
import type { ServiceEntity } from '@core/schemas/services.schema';
import { ServiceEntitySchema, toRequestPayload } from '@core/schemas/services.schema';

const QUERY_KEY = 'services';

/** The categories count their services and an employee lists theirs, so both change with them. */
const reload = (qc: QueryClient) =>
  Promise.all([QUERY_KEY, SERVICE_CATEGORIES_KEY, 'employees'].map((key) => qc.invalidateQueries({ queryKey: [key] })));

const ENDPOINT = '/services';

export interface ServicesPage {
  items: ServiceEntity[];
  totalItems: number;
  totalPages: number;
}

function buildQuery(params: Record<string, string | number | boolean | undefined>): string {
  const pairs: [string, string][] = [];
  for (const [k, v] of Object.entries(params)) {
    if (v === undefined || v === null || v === '') continue;
    pairs.push([k, String(v)]);
  }
  return new URLSearchParams(pairs).toString();
}

/** Shared by the hook and by a preload, so both mean the same cache entry. */
export function servicesQuery(client: RestClient, params: Record<string, string | number | boolean | undefined> = {}) {
  return {
    queryKey: [QUERY_KEY, params],
    queryFn: async (): Promise<ServicesPage> => {
      const qs = buildQuery({ per_page: 100, ...params });
      const res = await client.getWithHeaders<unknown[]>(`${ENDPOINT}${qs ? '?' + qs : ''}`);
      const items = res.data.map((raw) => ServiceEntitySchema.parse(raw));
      return { items, totalItems: res.totalItems, totalPages: res.totalPages };
    },
  };
}

export function useServices(
  client: RestClient,
  params: Record<string, string | number | boolean | undefined> = {},
  /** The rows on the screen stay until the new page or search is answered. */
  { keepRows = false }: { keepRows?: boolean } = {},
) {
  return useQuery<ServicesPage>({
    ...servicesQuery(client, params),
    placeholderData: keepRows ? (rows) => rows : undefined,
  });
}

export function useService(client: RestClient, id: number | undefined) {
  return useQuery<ServiceEntity>({
    queryKey: [QUERY_KEY, id],
    queryFn: async () => {
      const raw = await client.get<unknown>(`${ENDPOINT}/${id}?context=edit`);
      return ServiceEntitySchema.parse(raw);
    },
    enabled: !!id,
  });
}

export function useCreateService(client: RestClient) {
  const qc = useQueryClient();
  return useMutation<ServiceEntity, Error, Record<string, unknown>>({
    mutationFn: async (data) => {
      const raw = await client.post<unknown>(ENDPOINT, toRequestPayload(data));
      return ServiceEntitySchema.parse(raw);
    },
    onSuccess: () => reload(qc),
  });
}

export function useUpdateService(client: RestClient) {
  const qc = useQueryClient();
  return useMutation<ServiceEntity, Error, { id: number; data: Record<string, unknown> }>({
    mutationFn: async ({ id, data }) => {
      const raw = await client.put<unknown>(`${ENDPOINT}/${id}`, toRequestPayload(data));
      return ServiceEntitySchema.parse(raw);
    },
    onSuccess: () => reload(qc),
  });
}

export interface DeleteServiceArgs { id: number; force?: boolean }

export function useDeleteService(client: RestClient) {
  const qc = useQueryClient();
  return useMutation<unknown, Error, number | DeleteServiceArgs>({
    mutationFn: (arg) => {
      const id = typeof arg === 'number' ? arg : arg.id;
      const force = typeof arg === 'number' ? false : !!arg.force;
      const path = force ? `${ENDPOINT}/${id}?force=true` : `${ENDPOINT}/${id}`;
      return client.delete(path);
    },
    onSuccess: () => reload(qc),
  });
}
