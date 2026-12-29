import { useQuery, keepPreviousData } from '@tanstack/react-query';
import { useApiClient } from '@web/providers/ApiClientProvider';
import {
  AuditLogChoicesSchema,
  AuditLogPageSchema,
  type AuditLogChoices,
  type AuditLogFilters,
  type AuditLogPageData,
} from '@core/schemas/auditLog.schema';

const ENDPOINT = '/admin/audit-log';

export function useAuditLog(filters: AuditLogFilters, page: number, perPage: number) {
  const apiClient = useApiClient();
  const query = new URLSearchParams({ page: String(page), per_page: String(perPage) });
  for (const [name, value] of Object.entries(filters)) {
    if (value) query.set(name, value);
  }
  const address = `${ENDPOINT}?${query.toString()}`;

  return useQuery<AuditLogPageData>({
    queryKey: ['audit-log', address],
    queryFn: async () => AuditLogPageSchema.parse(await apiClient.get<unknown>(address)),
    placeholderData: keepPreviousData,
    // Somebody opens the log to see what has just happened.
    staleTime: 0,
  });
}

export function useAuditLogChoices() {
  const apiClient = useApiClient();

  return useQuery<AuditLogChoices>({
    queryKey: ['audit-log', 'filters'],
    queryFn: async () => AuditLogChoicesSchema.parse(await apiClient.get<unknown>(`${ENDPOINT}/filters`)),
  });
}
