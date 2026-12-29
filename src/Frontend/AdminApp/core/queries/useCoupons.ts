import {
  useQuery,
  useMutation,
  useQueryClient,
} from '@tanstack/react-query';
import type { RestClient } from '@core/api/restClient';
import type { CouponEntity, CouponFormData } from '@core/schemas/coupons.schema';
import { CouponEntitySchema, toRequestPayload } from '@core/schemas/coupons.schema';

const QUERY_KEY = 'coupons';
const ENDPOINT = '/coupons';

export interface CouponsPage {
  items: CouponEntity[];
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

export function useCoupons(
  client: RestClient,
  params: Record<string, string | number | boolean | undefined> = {},
  /** The rows on the screen stay until the new page or search is answered. */
  { keepRows = false }: { keepRows?: boolean } = {},
) {
  return useQuery<CouponsPage>({
    queryKey: [QUERY_KEY, params],
    queryFn: async () => {
      const qs = buildQuery({ per_page: 20, ...params });
      const res = await client.getWithHeaders<CouponEntity[]>(`${ENDPOINT}${qs ? '?' + qs : ''}`);
      const items = res.data.map((item) => CouponEntitySchema.parse(item));
      return { items, totalItems: res.totalItems, totalPages: res.totalPages };
    },
    placeholderData: keepRows ? (rows) => rows : undefined,
  });
}

export function useCoupon(client: RestClient, id: number | undefined) {
  return useQuery<CouponEntity>({
    queryKey: [QUERY_KEY, id],
    queryFn: async () => {
      const raw = await client.get<CouponEntity>(`${ENDPOINT}/${id}?context=edit`);
      return CouponEntitySchema.parse(raw);
    },
    enabled: !!id,
  });
}

export function useCreateCoupon(client: RestClient) {
  const qc = useQueryClient();
  return useMutation<CouponEntity, Error, CouponFormData>({
    mutationFn: async (data) => {
      const raw = await client.post<CouponEntity>(ENDPOINT, toRequestPayload(data));
      return CouponEntitySchema.parse(raw);
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: [QUERY_KEY] }),
  });
}

export function useUpdateCoupon(client: RestClient) {
  const qc = useQueryClient();
  return useMutation<CouponEntity, Error, { id: number; data: CouponFormData }>({
    mutationFn: async ({ id, data }) => {
      const raw = await client.put<CouponEntity>(`${ENDPOINT}/${id}`, toRequestPayload(data));
      return CouponEntitySchema.parse(raw);
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: [QUERY_KEY] }),
  });
}

export interface DeleteCouponArgs { id: number; force?: boolean }

export function useDeleteCoupon(client: RestClient) {
  const qc = useQueryClient();
  return useMutation<unknown, Error, number | DeleteCouponArgs>({
    mutationFn: (args) => {
      if (typeof args === 'number') {
        return client.delete(`${ENDPOINT}/${args}`);
      }
      const { id, force } = args;
      const path = force ? `${ENDPOINT}/${id}?force=true` : `${ENDPOINT}/${id}`;
      return client.delete(path);
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: [QUERY_KEY] }),
  });
}
