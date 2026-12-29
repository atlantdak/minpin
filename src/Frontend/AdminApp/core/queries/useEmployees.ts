// src/Frontend/AdminApp/core/queries/useEmployees.ts
//
// Canonical entity query hooks for Employees.
// Uses RestClient from @core/api/restClient — no @wordpress/* imports, no DOM.
//
import {
  useQuery,
  useMutation,
  useQueryClient,
} from '@tanstack/react-query';
import type { RestClient } from '@core/api/restClient';
import type { EmployeeEntity } from '@core/schemas/employees.schema';
import { EmployeeEntitySchema, toRequestPayload } from '@core/schemas/employees.schema';

const QUERY_KEY = 'employees';
const ENDPOINT = '/employees';

export interface EmployeesPage {
  items: EmployeeEntity[];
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
export function employeesQuery(client: RestClient, params: Record<string, string | number | boolean | undefined> = {}) {
  return {
    queryKey: [QUERY_KEY, params],
    queryFn: async (): Promise<EmployeesPage> => {
      const res = await client.getWithHeaders<unknown[]>(`${ENDPOINT}${qs({ per_page: 100, ...params })}`);
      const items = res.data.map(raw => EmployeeEntitySchema.parse(raw));
      return { items, totalItems: res.totalItems, totalPages: res.totalPages };
    },
  };
}

export function useEmployees(
  client: RestClient,
  params: Record<string, string | number | boolean | undefined> = {},
  /** The rows on the screen stay until the new page or search is answered. */
  { keepRows = false, enabled = true }: { keepRows?: boolean; enabled?: boolean } = {},
) {
  return useQuery<EmployeesPage>({
    ...employeesQuery(client, params),
    enabled,
    placeholderData: keepRows ? (rows) => rows : undefined,
  });
}

export function useEmployee(client: RestClient, id: number | undefined) {
  return useQuery<EmployeeEntity>({
    queryKey: [QUERY_KEY, id],
    queryFn: async () => {
      const raw = await client.get<unknown>(`${ENDPOINT}/${id}?context=edit`);
      return EmployeeEntitySchema.parse(raw);
    },
    enabled: !!id,
  });
}

export function useCreateEmployee(client: RestClient) {
  const qc = useQueryClient();
  return useMutation<EmployeeEntity, Error, Record<string, unknown>>({
    mutationFn: async (data) => {
      const raw = await client.post<unknown>(ENDPOINT, toRequestPayload(data));
      return EmployeeEntitySchema.parse(raw);
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: [QUERY_KEY] }),
  });
}

export function useUpdateEmployee(client: RestClient) {
  const qc = useQueryClient();
  return useMutation<EmployeeEntity, Error, { id: number; data: Record<string, unknown> }>({
    mutationFn: async ({ id, data }) => {
      const raw = await client.put<unknown>(`${ENDPOINT}/${id}`, toRequestPayload(data));
      return EmployeeEntitySchema.parse(raw);
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: [QUERY_KEY] }),
  });
}

export interface DeleteEmployeeArgs { id: number; force?: boolean }

export function useDeleteEmployee(client: RestClient) {
  const qc = useQueryClient();
  return useMutation<unknown, Error, number | DeleteEmployeeArgs>({
    mutationFn: (arg) => {
      const id = typeof arg === 'number' ? arg : arg.id;
      const force = typeof arg === 'number' ? false : !!arg.force;
      const path = force ? `${ENDPOINT}/${id}?force=true` : `${ENDPOINT}/${id}`;
      return client.delete(path);
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: [QUERY_KEY] }),
  });
}
