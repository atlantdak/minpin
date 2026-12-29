// src/Frontend/AdminApp/core/queries/useSettings.ts
//
// Settings REST client (PR 3.0 contract). Query/mutation functions are
// exported separately so they can be tested without rendering hooks and
// reused by `qc.fetchQuery` (the settings screen re-reads a group after a
// partial save).
import { useQuery, useMutation, useQueryClient, type QueryClient } from '@tanstack/react-query';
import { ApiError, type RestClient } from '@core/api/restClient';
import {
  SettingsIndexSchema,
  SettingsValuesSchema,
  type SettingsIndex,
  type SettingsValues,
} from '@core/schemas/settings.schema';

export const SETTINGS_KEY = 'settings';
/** Email previews and the email catalog (useEmailTools) are built from saved settings. */
export const EMAILS_KEY = 'emails';

/** The index carries every option of every field (~50 KB) — keep it for a while. */
const INDEX_STALE_TIME = 5 * 60_000;

function groupPath(groupId: string): string {
  return `/settings/${encodeURIComponent(groupId)}`;
}

export function settingsIndexQuery(client: RestClient) {
  return {
    queryKey: [SETTINGS_KEY, 'index'] as const,
    queryFn: async (): Promise<SettingsIndex> => SettingsIndexSchema.parse(await client.get<unknown>('/settings')),
    staleTime: INDEX_STALE_TIME,
  };
}

export function settingsGroupQuery(client: RestClient, groupId: string) {
  return {
    queryKey: [SETTINGS_KEY, 'group', groupId] as const,
    queryFn: async (): Promise<SettingsValues> => SettingsValuesSchema.parse(await client.get<unknown>(groupPath(groupId))),
  };
}

export function useSettingsIndex(client: RestClient) {
  return useQuery(settingsIndexQuery(client));
}

export function useSettingsGroup(client: RestClient, groupId: string | null) {
  return useQuery({
    ...settingsGroupQuery(client, groupId ?? ''),
    enabled: !!groupId,
  });
}

export interface SaveSettingsArgs {
  groupId: string;
  /** Only the changed keys — the server merges per key. */
  changes: SettingsValues;
  /**
   * Puts typed secret keys into the changes when the request is built. The
   * query cache keeps these arguments for minutes, so they hold no key.
   */
  reveal?: (changes: SettingsValues) => SettingsValues;
}

export async function saveSettingsRequest(client: RestClient, { groupId, changes, reveal }: SaveSettingsArgs): Promise<SettingsValues> {
  return SettingsValuesSchema.parse(await client.put<unknown>(groupPath(groupId), reveal ? reveal(changes) : changes));
}

/**
 * Drop every cached settings query: group values, and the index (its
 * `fallback` values are computed at request time and go stale after a save).
 * Emails go too, but the save does not wait for a new preview.
 */
export function invalidateSettings(qc: QueryClient): Promise<void> {
  void qc.invalidateQueries({ queryKey: [EMAILS_KEY] });
  // The move from another plugin compares currencies.
  void qc.invalidateQueries({ queryKey: ['import'] });
  return qc.invalidateQueries({ queryKey: [SETTINGS_KEY] });
}

export function useSaveSettings(client: RestClient) {
  const qc = useQueryClient();
  return useMutation<SettingsValues, unknown, SaveSettingsArgs>({
    mutationFn: (args) => saveSettingsRequest(client, args),
    // Also on error: a 500 minpin_settings_not_saved means some keys were written.
    onSettled: () => invalidateSettings(qc),
  });
}

/** Read a group from the server now (after a partial save), refreshing its cache. */
export function useRefetchSettingsGroup(client: RestClient): (groupId: string) => Promise<SettingsValues> {
  const qc = useQueryClient();
  return (groupId) => qc.fetchQuery(settingsGroupQuery(client, groupId));
}

export type SettingsSaveError =
  | { kind: 'invalid'; status: number; message: string; fieldErrors: Record<string, string> }
  | { kind: 'not_saved'; message: string; keys: string[] }
  | { kind: 'other'; message: string };

export function readSettingsSaveError(err: unknown): SettingsSaveError {
  if (err instanceof ApiError) {
    if (err.code === 'minpin_invalid_settings') {
      const raw = err.data?.errors;
      const fieldErrors: Record<string, string> = {};
      if (raw && typeof raw === 'object' && !Array.isArray(raw)) {
        for (const [key, msg] of Object.entries(raw as Record<string, unknown>)) {
          if (typeof msg === 'string') fieldErrors[key] = msg;
        }
      }
      return { kind: 'invalid', status: err.status, message: err.message, fieldErrors };
    }
    if (err.code === 'minpin_settings_not_saved') {
      const raw = err.data?.keys;
      const keys = Array.isArray(raw) ? raw.filter((k): k is string => typeof k === 'string') : [];
      return { kind: 'not_saved', message: err.message, keys };
    }
    return { kind: 'other', message: err.message };
  }
  if (err instanceof Error) return { kind: 'other', message: err.message };
  return { kind: 'other', message: String(err) };
}
