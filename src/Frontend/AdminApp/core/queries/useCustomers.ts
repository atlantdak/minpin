import {
  useQuery,
  useMutation,
  useQueryClient,
} from '@tanstack/react-query';
import type { RestClient } from '@core/api/restClient';
import type { CustomerEntity, CustomerFormData } from '@core/schemas/customers.schema';
import { toRequestPayload } from '@core/schemas/customers.schema';

const QUERY_KEY = 'customers';
const ENDPOINT = '/customers';

export interface CustomersPage {
  items: CustomerEntity[];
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

export function useCustomers(
  client: RestClient,
  params: Record<string, string | number | boolean | undefined> = {},
  /** The rows on the screen stay until the new page or search is answered. */
  { keepRows = false }: { keepRows?: boolean } = {},
) {
  return useQuery<CustomersPage>({
    queryKey: [QUERY_KEY, params],
    queryFn: async () => {
      const qs = buildQuery({ per_page: 20, ...params });
      const res = await client.getWithHeaders<CustomerEntity[]>(`${ENDPOINT}${qs ? '?' + qs : ''}`);
      return { items: res.data, totalItems: res.totalItems, totalPages: res.totalPages };
    },
    placeholderData: keepRows ? (rows) => rows : undefined,
  });
}

export function useCustomer(client: RestClient, id: number | undefined) {
  return useQuery<CustomerEntity>({
    queryKey: [QUERY_KEY, id],
    queryFn: () => client.get<CustomerEntity>(`${ENDPOINT}/${id}?context=edit`),
    enabled: !!id,
  });
}

export function useCreateCustomer(client: RestClient) {
  const qc = useQueryClient();
  return useMutation<CustomerEntity, Error, CustomerFormData>({
    mutationFn: (data) =>
      client.post<CustomerEntity>(ENDPOINT, toRequestPayload(data)),
    onSuccess: () => qc.invalidateQueries({ queryKey: [QUERY_KEY] }),
  });
}

export function useUpdateCustomer(client: RestClient) {
  const qc = useQueryClient();
  return useMutation<CustomerEntity, Error, { id: number; data: CustomerFormData }>({
    mutationFn: ({ id, data }) =>
      client.put<CustomerEntity>(`${ENDPOINT}/${id}`, toRequestPayload(data)),
    onSuccess: () => qc.invalidateQueries({ queryKey: [QUERY_KEY] }),
  });
}

export interface DeleteCustomerArgs { id: number; force?: boolean }

/** Erases the personal data; with `force` deletes the customer. Both may be repeated. */
export function useDeleteCustomer(client: RestClient) {
  const qc = useQueryClient();
  return useMutation<{ failed_addons?: string[] }, Error, DeleteCustomerArgs>({
    mutationFn: ({ id, force }) => {
      const path = force ? `${ENDPOINT}/${id}?force=true` : `${ENDPOINT}/${id}`;
      return client.delete(path);
    },
    // Everything, after a failure too: the name is also in bookings, payments and the activity.
    // The card of a deleted customer is still open: asked again it would answer 404.
    onSettled: (_answer, error, { force }) => {
      void qc.invalidateQueries({ refetchType: force && !error ? 'none' : 'active' });
    },
  });
}
