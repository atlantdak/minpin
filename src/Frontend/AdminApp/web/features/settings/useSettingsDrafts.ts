// Drafts of the settings screen, kept per group while the screen is open: a
// section with edits keeps them when the owner looks at another section (the
// dot at the section in the list says so). Only the open group is fetched;
// each fresh server answer folds into its draft without losing edits.
import { useCallback, useEffect, useMemo, useState } from 'react';
import { useRestClient } from '@web/providers/RestClientProvider';
import { useSettingsGroup } from '@core/queries/useSettings';
import type { SettingValue, SettingsValues } from '@core/schemas/settings.schema';
import { changedKeys, mergeServerValues, valuesEqual } from './lib/draft';

export interface GroupDraft {
  base: SettingsValues;
  draft: SettingsValues;
}

export interface SettingsDrafts {
  /** Saved values of the open group (null until loaded). */
  base: SettingsValues | null;
  /** Draft of the open group (null until loaded). */
  draft: SettingsValues | null;
  isLoading: boolean;
  isError: boolean;
  error: unknown;
  refetch: () => void;
  /** Change one field of the open group. */
  setValue: (key: string, value: SettingValue) => void;
  discard: (groupId: string) => void;
  /**
   * Fresh values from the server become the base. Unsent edits stay. A key in
   * `sent` whose draft still holds the sent value takes the server value (the
   * server may have normalised it, e.g. trimmed an address).
   */
  acceptSaved: (groupId: string, values: SettingsValues, sent?: SettingsValues) => void;
  /** Saved values and draft of any group kept in memory. */
  valuesOf: (groupId: string) => GroupDraft | null;
  isDirty: (groupId: string) => boolean;
  changed: (groupId: string) => string[];
  dirtyGroups: () => string[];
}

export function useSettingsDrafts(groupId: string | null): SettingsDrafts {
  const client = useRestClient();
  const query = useSettingsGroup(client, groupId);
  const [drafts, setDrafts] = useState<Record<string, GroupDraft>>({});
  const server = query.data;

  useEffect(() => {
    if (!groupId || !server) return;
    setDrafts((prev) => {
      const entry = prev[groupId];
      return {
        ...prev,
        [groupId]: entry ? mergeServerValues(entry.base, entry.draft, server) : { base: server, draft: server },
      };
    });
  }, [groupId, server]);

  // Until the effect above runs, the open group reads straight from the query.
  const current: GroupDraft | null = groupId
    ? drafts[groupId] ?? (server ? { base: server, draft: server } : null)
    : null;

  const setValue = useCallback(
    (key: string, value: SettingValue) => {
      if (!groupId) return;
      setDrafts((prev) => {
        const entry = prev[groupId] ?? (server ? { base: server, draft: server } : null);
        if (!entry) return prev;
        return { ...prev, [groupId]: { base: entry.base, draft: { ...entry.draft, [key]: value } } };
      });
    },
    [groupId, server],
  );

  const discard = useCallback((id: string) => {
    setDrafts((prev) => (prev[id] ? { ...prev, [id]: { base: prev[id].base, draft: { ...prev[id].base } } } : prev));
  }, []);

  const acceptSaved = useCallback((id: string, values: SettingsValues, sent?: SettingsValues) => {
    setDrafts((prev) => {
      const entry = prev[id] ?? { base: values, draft: values };
      const merged = mergeServerValues(entry.base, entry.draft, values);
      if (sent) {
        for (const key of Object.keys(sent)) {
          if (key in values && valuesEqual(entry.draft[key], sent[key])) merged.draft[key] = values[key];
        }
      }
      return { ...prev, [id]: merged };
    });
  }, []);

  const valuesOf = useCallback(
    (id: string): GroupDraft | null => drafts[id] ?? (id === groupId && server ? { base: server, draft: server } : null),
    [drafts, groupId, server],
  );
  const changed = useCallback(
    (id: string) => {
      const entry = drafts[id];
      return entry ? changedKeys(entry.base, entry.draft) : [];
    },
    [drafts],
  );
  const isDirty = useCallback((id: string) => changed(id).length > 0, [changed]);
  const dirtyGroups = useCallback(() => Object.keys(drafts).filter((id) => isDirty(id)), [drafts, isDirty]);

  const { refetch } = query;
  return useMemo(
    () => ({
      base: current?.base ?? null,
      draft: current?.draft ?? null,
      isLoading: query.isLoading,
      isError: query.isError,
      error: query.error,
      refetch: () => void refetch(),
      setValue,
      discard,
      acceptSaved,
      valuesOf,
      isDirty,
      changed,
      dirtyGroups,
    }),
    [current?.base, current?.draft, query.isLoading, query.isError, query.error, refetch, setValue, discard, acceptSaved, valuesOf, isDirty, changed, dirtyGroups],
  );
}
