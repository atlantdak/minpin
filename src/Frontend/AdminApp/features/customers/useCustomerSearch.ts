import { useQuery } from '@tanstack/react-query';
import { useRestClient } from '@web/providers/RestClientProvider';
import { useDebouncedValue } from '../../hooks/useDebouncedValue';
import { CustomerEntitySchema, type CustomerEntity } from '../../core/schemas/customer.schema';

/** The customers added last: offered as tiles before anything is typed. */
export function useRecentCustomers() {
  const client = useRestClient();
  const { data = [] } = useQuery<CustomerEntity[]>({
    queryKey: ['customers', 'recent'] as const,
    queryFn: async () => {
      const raw = await client.get<unknown[]>('/customers?orderby=id&order=desc&per_page=4&is_erased=0');
      return (raw as unknown[]).map((r) => CustomerEntitySchema.parse(r));
    },
    staleTime: 30_000,
  });
  return data;
}

/**
 * Debounced customer typeahead search.
 *
 * - Does not fire until `query` has ≥ 2 chars (enabled guard).
 * - Debounces 300ms to avoid hammering the API on each keystroke (D13).
 * - Query key: ['customers', 'search', debouncedQuery] (§4.1).
 * - A reply CustomerEntitySchema rejects fails the query: `isError` lets the typeahead say so
 *   instead of showing "no customers" (spec F41).
 */
export function useCustomerSearch(query: string) {
  const client = useRestClient();
  const debouncedQuery = useDebouncedValue(query.trim(), 300);

  const { data = [], isLoading, isError } = useQuery<CustomerEntity[]>({
    queryKey: ['customers', 'search', debouncedQuery] as const,
    queryFn: async () => {
      const qs = new URLSearchParams({ search: debouncedQuery, per_page: '10', is_erased: '0' }).toString();
      const raw = await client.get<unknown[]>(`/customers?${qs}`);
      return (raw as unknown[]).map((r) => CustomerEntitySchema.parse(r));
    },
    enabled: debouncedQuery.length >= 2,
    staleTime: 30_000,
  });

  return { data, isLoading, isError };
}
