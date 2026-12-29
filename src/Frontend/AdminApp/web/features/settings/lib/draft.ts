// Draft bookkeeping for the settings screen: which fields the owner changed,
// and how a fresh server answer folds into a draft without losing edits.
import type { SettingItem, SettingValue, SettingsValues } from '@core/schemas/settings.schema';

function entriesEqual(a: string | SettingItem, b: string | SettingItem): boolean {
  if (typeof a === 'string' || typeof b === 'string') return a === b;
  return changedKeys(a, b).length === 0;
}

/** Strict equality ('2' ≠ 2); lists compare entry by entry. */
export function valuesEqual(a: SettingValue | undefined, b: SettingValue | undefined): boolean {
  if (Array.isArray(a) || Array.isArray(b)) {
    if (!Array.isArray(a) || !Array.isArray(b) || a.length !== b.length) return false;
    return a.every((entry, i) => entriesEqual(entry, b[i]));
  }
  return a === b;
}

/** Keys whose draft value differs from the saved one (all keys of both, or only `keys`). */
export function changedKeys(base: SettingsValues, draft: SettingsValues, keys?: string[]): string[] {
  const candidates = keys ?? Array.from(new Set([...Object.keys(base), ...Object.keys(draft)]));
  return candidates.filter((key) => !valuesEqual(base[key], draft[key]));
}

/**
 * The server sent fresh values: they become the new base. A draft field the
 * owner left alone (equal to the old base) takes the server value; a field the
 * owner changed keeps the change. A field the server no longer has is gone:
 * a saved choice may bring other fields.
 */
export function mergeServerValues(
  prevBase: SettingsValues,
  draft: SettingsValues,
  server: SettingsValues,
): { base: SettingsValues; draft: SettingsValues } {
  const next: SettingsValues = Object.fromEntries(Object.entries(draft).filter(([key]) => key in server));
  for (const key of Object.keys(server)) {
    if (!(key in draft) || valuesEqual(draft[key], prevBase[key])) {
      next[key] = server[key];
    }
  }
  return { base: { ...server }, draft: next };
}
