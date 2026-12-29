import { useCallback } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import type { RestClient } from '@core/api/restClient';
import { ImportListSchema, ImportSourceSchema, type ImportSource } from '@core/schemas/import.schema';

export function useImportSources(client: RestClient) {
  return useQuery<ImportSource[]>({
    queryKey: ['import'],
    queryFn: async () => ImportListSchema.parse(await client.get<unknown>('/import')).items,
    staleTime: 0,
  });
}

/** Everything on the other screens may have new records now. */
export function useRefreshEverything(): () => Promise<void> {
  const qc = useQueryClient();
  return useCallback(() => qc.invalidateQueries(), [qc]);
}

/** Moves the next portion and says how much is moved by now. */
export async function moveNext(client: RestClient, id: string): Promise<ImportSource> {
  return ImportSourceSchema.parse(await client.post<unknown>(`/import/${id}`, {}));
}
