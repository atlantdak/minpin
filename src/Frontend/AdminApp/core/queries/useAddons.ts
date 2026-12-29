import { useCallback } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import type { RestClient } from '@core/api/restClient';
import { AddonListSchema, LicenseAnswerSchema, type AddonList } from '@core/schemas/addons.schema';

const KEY = 'addons';

export function useAddons(client: RestClient) {
  return useQuery<AddonList>({
    queryKey: [KEY],
    queryFn: async () => AddonListSchema.parse(await client.get<unknown>('/addons')),
    // Add-ons are switched on another screen.
    staleTime: 0,
  });
}

export function useRefreshAddons(): () => Promise<void> {
  const qc = useQueryClient();
  return useCallback(() => qc.invalidateQueries({ queryKey: [KEY] }), [qc]);
}

/** The click lets the site ask the website of the product; nothing is asked without it. */
export function useAskShop(client: RestClient): () => Promise<void> {
  const qc = useQueryClient();
  return useCallback(async () => {
    qc.setQueryData([KEY], AddonListSchema.parse(await client.get<unknown>('/addons?ask_shop=1')));
  }, [client, qc]);
}

/** Like the Plugins screen of WordPress. The add-on itself starts, or is gone, with the next page. */
export async function switchAddon(client: RestClient, id: string, active: boolean): Promise<void> {
  await client.post<unknown>(`/addons/${id}`, { active });
}

/** The names of the add-ons the key was for: several for a key of the bundle. */
export async function activateLicense(client: RestClient, key: string): Promise<string[]> {
  return LicenseAnswerSchema.parse(await client.post<unknown>('/addons/license', { key })).activated;
}
