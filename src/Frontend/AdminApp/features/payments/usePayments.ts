import { useQuery, keepPreviousData } from '@tanstack/react-query';
import { z } from 'zod';
import { useRestClient } from '@web/providers/RestClientProvider';
import {
  PaymentListItemSchema,
  PaymentSummarySchema,
  type PaymentFilters,
  type PaymentListItem,
  type PaymentSummary,
} from '@core/schemas/paymentList.schema';

/** The filters as a query string, for the list, its totals and its file alike. */
export function paymentQuery(filters: PaymentFilters, extra: Record<string, string> = {}): string {
  const query = new URLSearchParams();
  for (const [name, value] of Object.entries({ ...filters, ...extra })) {
    if (value) query.set(name, value);
  }
  return query.toString();
}

export interface PaymentPage { items: PaymentListItem[]; totalItems: number; totalPages: number }

// staleTime 0: a refund made in a booking has to be there on the way back.
export function usePayments(filters: PaymentFilters, orderby: string, order: string, page: number, perPage: number) {
  const client = useRestClient();
  const query = paymentQuery(filters, { orderby, order, page: String(page), per_page: String(perPage) });
  return useQuery<PaymentPage>({
    queryKey: ['payments', 'list', query],
    queryFn: async () => {
      const { data, totalItems, totalPages } = await client.getWithHeaders<unknown>(`/payments?${query}`);
      return { items: z.array(PaymentListItemSchema).parse(data), totalItems, totalPages };
    },
    placeholderData: keepPreviousData,
    staleTime: 0,
  });
}

export function usePaymentSummary(filters: PaymentFilters) {
  const client = useRestClient();
  // The status does not change the totals.
  const query = paymentQuery({ ...filters, status: undefined });
  return useQuery<PaymentSummary>({
    queryKey: ['payments', 'summary', query],
    queryFn: async () => PaymentSummarySchema.parse(await client.get<unknown>(`/payments/summary${query ? `?${query}` : ''}`)),
    placeholderData: keepPreviousData,
    staleTime: 0,
  });
}
