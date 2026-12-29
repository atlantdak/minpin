import { useQuery, keepPreviousData } from '@tanstack/react-query';
import { useRestClient } from '@web/providers/RestClientProvider';
import { AnalyticsSchema, SliceSchema, type Analytics, type SliceRow } from '@core/schemas/analytics.schema';

export const SLICES = ['service', 'employee', 'location', 'status', 'source', 'coupon', 'gateway'] as const;
export type Slice = (typeof SLICES)[number];

/** `query` is the period and the filters, as the server reads them. */
export function useAnalytics(query: string) {
  const client = useRestClient();
  return useQuery<Analytics>({
    queryKey: ['analytics', 'overview', query],
    queryFn: async () => AnalyticsSchema.parse(await client.get<unknown>(`/reports/analytics?${query}`)),
    placeholderData: keepPreviousData,
  });
}

export function useAnalyticsSlice(by: Slice, query: string) {
  const client = useRestClient();
  return useQuery<SliceRow[]>({
    queryKey: ['analytics', 'slice', by, query],
    queryFn: async () => SliceSchema.parse(await client.get<unknown>(`/reports/analytics/slice?by=${by}&${query}`)).rows,
    // Rows of another slice under the new headings would be a lie: only the same slice stays on screen.
    placeholderData: (previous, last) => (last?.queryKey[2] === by ? previous : undefined),
  });
}
