// Stand-ins for the settings query hooks, for tests only. TanStack hooks do not
// come up in this Preact test setup (react/jsx-runtime is not aliased — see
// tests/js/core/queries/useSettings.test.ts), so these keep the same contract
// on plain hooks: the real request functions and zod schemas, a small cache
// with a stable `data` reference, and every group re-read after a save
// (invalidation of the whole ['settings'] prefix in the real hook).
//
//   vi.mock('@core/queries/useSettings', async (importOriginal) => {
//     const actual = await importOriginal<typeof import('@core/queries/useSettings')>();
//     return { ...actual, ...(await import('./lib/testSettingsQueries')).fakeSettingsHooks(actual) };
//   });
import { useCallback, useEffect, useState } from 'react';
import type { RestClient } from '@core/api/restClient';
// Types only: the real module is the one being mocked, so its functions come
// in as an argument (importing it here would wait on its own mock).
import type * as SettingsQueries from '@core/queries/useSettings';
import type { SaveSettingsArgs } from '@core/queries/useSettings';
import type { SettingsIndex, SettingsValues } from '@core/schemas/settings.schema';

interface Entry<T> {
  data?: T;
  error?: unknown;
  loading: boolean;
}

type Listener = () => void;

const cache = new Map<string, Entry<unknown>>();
const listeners = new Set<Listener>();
const notify = () => listeners.forEach((fn) => fn());

/** Forget cached answers between tests. */
export function resetFakeSettingsCache(): void {
  cache.clear();
}

async function load<T>(key: string, fn: () => Promise<T>): Promise<T> {
  cache.set(key, { ...(cache.get(key) ?? {}), loading: true });
  notify();
  try {
    const data = await fn();
    cache.set(key, { data, loading: false });
    notify();
    return data;
  } catch (error) {
    cache.set(key, { error, loading: false });
    notify();
    throw error;
  }
}

function useEntry<T>(key: string | null, fn: () => Promise<T>) {
  const [, force] = useState(0);
  useEffect(() => {
    const listener = () => force((n) => n + 1);
    listeners.add(listener);
    return () => {
      listeners.delete(listener);
    };
  }, []);
  useEffect(() => {
    if (key && !cache.has(key)) void load(key, fn).catch(() => {});
    // `fn` is rebuilt every render; the key names the request.
  }, [key]);
  const entry = (key ? cache.get(key) : undefined) as Entry<T> | undefined;
  const refetch = useCallback(() => {
    if (key) void load(key, fn).catch(() => {});
  }, [key]);
  return {
    data: entry?.data,
    isLoading: !!key && (!entry || (entry.loading && entry.data === undefined)),
    isError: !!entry?.error,
    error: entry?.error ?? null,
    refetch,
  };
}

let reloadGroups: (() => Promise<void>) | null = null;

export function fakeSettingsHooks(real: typeof SettingsQueries) {
  const { saveSettingsRequest, settingsGroupQuery, settingsIndexQuery } = real;
  return {
    useSettingsIndex(client: RestClient) {
      return useEntry<SettingsIndex>('index', () => settingsIndexQuery(client).queryFn());
    },
    useSettingsGroup(client: RestClient, groupId: string | null) {
      reloadGroups = async () => {
        const groups = [...cache.keys()].filter((k) => k.startsWith('group:'));
        await Promise.all(
          groups.map((k) => load(k, () => settingsGroupQuery(client, k.slice(6)).queryFn()).catch(() => undefined)),
        );
      };
      return useEntry<SettingsValues>(groupId ? `group:${groupId}` : null, () =>
        settingsGroupQuery(client, groupId ?? '').queryFn(),
      );
    },
    useSaveSettings(client: RestClient) {
      const [isPending, setPending] = useState(false);
      const mutateAsync = async (args: SaveSettingsArgs) => {
        setPending(true);
        try {
          return await saveSettingsRequest(client, args);
        } finally {
          setPending(false);
          await reloadGroups?.();
        }
      };
      return { mutateAsync, isPending };
    },
    useRefetchSettingsGroup(client: RestClient) {
      return (groupId: string) => load(`group:${groupId}`, () => settingsGroupQuery(client, groupId).queryFn());
    },
  };
}
