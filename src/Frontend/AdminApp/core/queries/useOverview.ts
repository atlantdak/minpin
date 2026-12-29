import { useQuery } from '@tanstack/react-query';
import type { RestClient } from '@core/api/restClient';
import { OverviewDataSchema, RevenueRangeSchema, type OverviewData, type RevenuePoint } from '@core/schemas/overview.schema';

/** Every booking change invalidates this key (['overview']): the dashboard counts bookings. */
export const OVERVIEW_QUERY_KEY = 'overview';
const ENDPOINT = '/reports/overview';

/**
 * Fetches the admin dashboard payload from GET minpin/v1/reports/overview and
 * validates it against the canonical schema. Returns the standard
 * react-query result ({ data, isLoading, isError, error }).
 */
export function useOverview(client: RestClient) {
  return useQuery<OverviewData>({
    queryKey: [OVERVIEW_QUERY_KEY],
    queryFn: async () => {
      const raw = await client.get<unknown>(ENDPOINT);
      return OverviewDataSchema.parse(raw);
    },
  });
}

/** The 30-day revenue points — asked for only when the viewer switches the chart to 30 days. */
export function useRevenue30(client: RestClient, enabled: boolean) {
  return useQuery<RevenuePoint[]>({
    enabled,
    queryKey: [OVERVIEW_QUERY_KEY, 'revenue', 30],
    queryFn: async () => RevenueRangeSchema.parse(await client.get<unknown>('/reports/revenue?days=30')).points,
  });
}
