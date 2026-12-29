/**
 * useSavedViews — Task 3 (bookings-list-filters)
 *
 * Saved bookings-list views live in the user's profile (bookingsSavedViews
 * preference key), not localStorage — they follow the user across devices
 * and are protected by the same optimistic PATCH + rollback as every other
 * preference. See UserPreferencesSchema::normalizeSavedViews() for the
 * server-side shape this mirrors.
 *
 * No star: views are just a flat list the caller orders however it likes.
 *
 * Every write takes optional { onSuccess, onError }: the list changes at once (optimistic), but
 * whether the profile actually kept it is known only when the PATCH answers — "saved" is said then,
 * and a refusal (31st view, expired nonce, offline) is reported instead of passing silently.
 */
import { useCallback, useMemo } from 'react';
import { usePreferences, useMutatePreferences } from '@core/queries/usePreferences';
import type { PresetFields } from '../filters/bookingPresets';

/** Mirrors UserPreferencesSchema::MAX_SAVED_VIEWS — the server refuses a longer list. */
export const MAX_SAVED_VIEWS = 30;

/** Mirrors assertSavedViewSearch() (mb_strlen ≤ 100) — the server refuses a longer search. */
export const SAVED_VIEW_SEARCH_MAX = 100;

export interface SavedView {
  id: string;
  label: string;
  filters: PresetFields;
}

export interface SavedViewWriteCallbacks {
  /** The profile PATCH answered: the change is stored. */
  onSuccess?: () => void;
  /** The PATCH failed (the list has already rolled back) — or, for save(), the limit was reached. */
  onError?: (error: unknown) => void;
}

export interface UseSavedViewsReturn {
  views: SavedView[];
  /**
   * Appends a new view and PATCHes the whole list; returns the created view. With
   * MAX_SAVED_VIEWS views already saved nothing is sent: returns null and calls onError.
   */
  save: (label: string, filters: PresetFields, callbacks?: SavedViewWriteCallbacks) => SavedView | null;
  /** No-op when `id` is not a known view. */
  rename: (id: string, label: string, callbacks?: SavedViewWriteCallbacks) => void;
  /** No-op (returns null) when `id` is not a known view; otherwise the removed view + its original index, for Undo. */
  remove: (id: string, callbacks?: SavedViewWriteCallbacks) => { view: SavedView; index: number } | null;
  /**
   * Re-inserts `view` at `index` (pairs with remove()'s return for Undo). No-op when a view with
   * that id is already listed — e.g. the delete failed and rolled back before Undo was pressed.
   */
  restore: (view: SavedView, index: number, callbacks?: SavedViewWriteCallbacks) => void;
  /** Trimmed, case-insensitive name comparison; `exceptId` excludes a view from the check (renaming to its own name). */
  isNameTaken: (label: string, exceptId?: string) => boolean;
}

function normalizeName(label: string): string {
  return label.trim().toLowerCase();
}

/** The search a view may keep: at most SAVED_VIEW_SEARCH_MAX characters (code points, like mb_strlen). */
function storableFilters(filters: PresetFields): PresetFields {
  if (typeof filters.search !== 'string') return filters;
  const chars = Array.from(filters.search);
  if (chars.length <= SAVED_VIEW_SEARCH_MAX) return filters;
  return { ...filters, search: chars.slice(0, SAVED_VIEW_SEARCH_MAX).join('') };
}

export function useSavedViews(): UseSavedViewsReturn {
  const { data: prefs } = usePreferences();
  const { mutateAsync } = useMutatePreferences();

  const views = useMemo(() => (prefs?.bookingsSavedViews ?? []) as SavedView[], [prefs?.bookingsSavedViews]);

  // mutateAsync, not mutate(patch, { onSuccess, onError }): TanStack runs mutate()'s per-call
  // callbacks only for the LATEST call of the observer, so a second quick write (two deletes in a
  // row) would swallow the first one's failure. Each promise settles its own callbacks.
  const persist = useCallback(
    (next: SavedView[], callbacks?: SavedViewWriteCallbacks) => {
      mutateAsync({ bookingsSavedViews: next }).then(
        () => callbacks?.onSuccess?.(),
        (error: unknown) => callbacks?.onError?.(error),
      );
    },
    [mutateAsync],
  );

  const save = useCallback(
    (label: string, filters: PresetFields, callbacks?: SavedViewWriteCallbacks): SavedView | null => {
      if (views.length >= MAX_SAVED_VIEWS) {
        callbacks?.onError?.(new Error(`At most ${MAX_SAVED_VIEWS} saved views`));
        return null;
      }
      const view: SavedView = {
        id: `view_${Date.now().toString(36)}`,
        label: label.trim(),
        filters: storableFilters(filters),
      };
      persist([...views, view], callbacks);
      return view;
    },
    [views, persist],
  );

  const rename = useCallback(
    (id: string, label: string, callbacks?: SavedViewWriteCallbacks) => {
      if (!views.some((view) => view.id === id)) return;
      persist(
        views.map((view) => (view.id === id ? { ...view, label: label.trim() } : view)),
        callbacks,
      );
    },
    [views, persist],
  );

  const remove = useCallback(
    (id: string, callbacks?: SavedViewWriteCallbacks): { view: SavedView; index: number } | null => {
      const index = views.findIndex((view) => view.id === id);
      if (index === -1) return null;
      const view = views[index];
      persist(views.filter((v) => v.id !== id), callbacks);
      return { view, index };
    },
    [views, persist],
  );

  const restore = useCallback(
    (view: SavedView, index: number, callbacks?: SavedViewWriteCallbacks) => {
      if (views.some((v) => v.id === view.id)) return;
      const next = [...views];
      next.splice(index, 0, view);
      persist(next, callbacks);
    },
    [views, persist],
  );

  const isNameTaken = useCallback(
    (label: string, exceptId?: string): boolean => {
      const normalized = normalizeName(label);
      return views.some((view) => view.id !== exceptId && normalizeName(view.label) === normalized);
    },
    [views],
  );

  return { views, save, rename, remove, restore, isNameTaken };
}
