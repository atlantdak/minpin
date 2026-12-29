import { useQuery, keepPreviousData } from '@tanstack/react-query';
import type { RestClient } from '@core/api/restClient';
import { LogRowsSchema } from '@core/schemas/settings.schema';

export const SECTION_LOG_KEY = 'section-log';

/** A page of the log of a settings section. */
export function useSectionLog(client: RestClient, path: string, page: number) {
  return useQuery({
    queryKey: [SECTION_LOG_KEY, path, page],
    queryFn: async () => {
      const { data, totalPages } = await client.getWithHeaders<unknown>(`${path}?page=${page}`);
      return { rows: LogRowsSchema.parse(data), totalPages };
    },
    placeholderData: keepPreviousData,
    // Somebody opens the log to see what has just happened.
    staleTime: 0,
  });
}
