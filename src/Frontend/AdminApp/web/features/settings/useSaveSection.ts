// Saving one settings section: client checks of the changed fields, the
// section's "before save" question, the PUT with only the changed keys, and
// reading the server's answer back into the draft, the fields and a notice.
import { useCallback, useMemo, useRef, useState, type MutableRefObject } from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import { useRestClient } from '@web/providers/RestClientProvider';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { readSettingsSaveError, useRefetchSettingsGroup, useSaveSettings } from '@core/queries/useSettings';
import { fieldsOf, type SettingsGroupSchema, type SettingsValues } from '@core/schemas/settings.schema';
import { changedKeys } from './lib/draft';
import type { SecretVault } from './lib/secrets';
import { shortLabel } from './lib/shortLabels';
import { validateField } from './lib/validateField';
import { sectionModule, type AfterSave, type BeforeSave, type SaveHooks } from './sectionRegistry';
import type { SettingsDrafts } from './useSettingsDrafts';

/* ── Hooks a section body registers ─────────────────────────────────────── */

interface HookSlots {
  before: BeforeSave | null;
  after: AfterSave | null;
  reset: (() => void) | null;
  reveal: ((key: string) => void) | null;
}

const NO_HOOKS: HookSlots = { before: null, after: null, reset: null, reveal: null };

export function useSaveHooks(): { hooks: SaveHooks; slots: MutableRefObject<HookSlots> } {
  const slots = useRef<HookSlots>({ ...NO_HOOKS });
  const hooks = useMemo<SaveHooks>(
    () => ({
      setBeforeSave: (fn) => {
        slots.current.before = fn;
      },
      setAfterSave: (fn) => {
        slots.current.after = fn;
      },
      setOnReset: (fn) => {
        slots.current.reset = fn;
      },
      setReveal: (fn) => {
        slots.current.reveal = fn;
      },
    }),
    [],
  );
  return { hooks, slots };
}

/* ── What the fields show: touched, tried, server errors ────────────────── */

type PerGroup<T> = Record<string, T>;

export interface SectionFeedback {
  touch: (groupId: string, key: string) => void;
  /** The owner changed the field: its server error no longer applies. */
  clearServerError: (groupId: string, key: string) => void;
  /** Errors to show in a group, given its current client errors. */
  visible: (groupId: string, client: Record<string, string>) => Record<string, string>;
  markTried: (groupId: string) => void;
  setServerErrors: (groupId: string, errors: Record<string, string>) => void;
  /** Forget touches, the save attempt and server errors (Discard, successful save). */
  reset: (groupId: string) => void;
}

export function useSectionFeedback(): SectionFeedback {
  const [touched, setTouched] = useState<PerGroup<Record<string, true>>>({});
  const [tried, setTried] = useState<PerGroup<boolean>>({});
  const [server, setServer] = useState<PerGroup<Record<string, string>>>({});

  const touch = useCallback((groupId: string, key: string) => {
    setTouched((prev) => (prev[groupId]?.[key] ? prev : { ...prev, [groupId]: { ...prev[groupId], [key]: true } }));
  }, []);
  const clearServerError = useCallback((groupId: string, key: string) => {
    setServer((prev) => {
      if (!prev[groupId] || !(key in prev[groupId])) return prev;
      const next = { ...prev[groupId] };
      delete next[key];
      return { ...prev, [groupId]: next };
    });
  }, []);
  const visible = useCallback(
    (groupId: string, client: Record<string, string>) => {
      const out: Record<string, string> = {};
      for (const [key, msg] of Object.entries(client)) {
        if (tried[groupId] || touched[groupId]?.[key]) out[key] = msg;
      }
      return { ...out, ...server[groupId] };
    },
    [tried, touched, server],
  );
  const markTried = useCallback((groupId: string) => setTried((prev) => ({ ...prev, [groupId]: true })), []);
  const setServerErrors = useCallback(
    (groupId: string, errors: Record<string, string>) => setServer((prev) => ({ ...prev, [groupId]: errors })),
    [],
  );
  const reset = useCallback((groupId: string) => {
    setTouched((prev) => ({ ...prev, [groupId]: {} }));
    setTried((prev) => ({ ...prev, [groupId]: false }));
    setServer((prev) => ({ ...prev, [groupId]: {} }));
  }, []);

  return useMemo(
    () => ({ touch, clearServerError, visible, markTried, setServerErrors, reset }),
    [touch, clearServerError, visible, markTried, setServerErrors, reset],
  );
}

/* ── Client checks ───────────────────────────────────────────────────────── */

/** Keys the owner changed (read-only ones never count). */
export function editableChanged(group: SettingsGroupSchema, base: SettingsValues, draft: SettingsValues): string[] {
  const fields = fieldsOf(group);
  return changedKeys(base, draft).filter((key) => fields[key] && !fields[key].read_only);
}

/**
 * Client errors of the changed fields and of the fields checked together with
 * them. An old invalid value the owner did not touch is left alone, so it does
 * not block saving another field.
 */
export function changedErrors(group: SettingsGroupSchema, base: SettingsValues, draft: SettingsValues): Record<string, string> {
  const fields = fieldsOf(group);
  const module = sectionModule(group.id);
  const keys = new Set(editableChanged(group, base, draft));
  for (const linked of module.linkedKeys ?? []) {
    if (linked.some((key) => keys.has(key))) linked.forEach((key) => keys.add(key));
  }
  const errors: Record<string, string> = {};
  for (const key of keys) {
    const field = fields[key];
    if (!field || field.read_only) continue;
    const msg = validateField(field, draft[key]);
    if (msg) errors[key] = msg;
  }
  if (module.validate) {
    const extra = module.validate(draft, group);
    for (const key of keys) {
      if (!errors[key] && extra[key]) errors[key] = extra[key];
    }
  }
  return errors;
}

function focusFirstInvalid(): void {
  setTimeout(() => {
    document.querySelector<HTMLElement>('.settings-page [aria-invalid="true"]')?.focus();
  }, 0);
}

/* ── Save ────────────────────────────────────────────────────────────────── */

export interface SaveSectionDeps {
  groups: SettingsGroupSchema[];
  /** The open group — only its body's hooks run. */
  currentId: string | null;
  drafts: SettingsDrafts;
  feedback: SectionFeedback;
  slots: MutableRefObject<HookSlots>;
  /** Typed secret keys: they join the changes only in the request. */
  secrets: SecretVault;
}

export function useSaveSection({ groups, currentId, drafts, feedback, slots, secrets }: SaveSectionDeps) {
  const client = useRestClient();
  const refetchGroup = useRefetchSettingsGroup(client);
  const { addNotice } = useAppNotices();
  const mutation = useSaveSettings(client);
  const [saving, setSaving] = useState(false);
  const busy = useRef(false);

  const save = useCallback(
    async (groupId: string): Promise<boolean> => {
      const group = groups.find((g) => g.id === groupId);
      const values = drafts.valuesOf(groupId);
      if (!group || !values || busy.current) return false;
      const { base, draft } = values;
      const own = groupId === currentId ? slots.current : NO_HOOKS;

      // The section's fields are not all on the screen: name them and lead to the first.
      const noticeOfErrors = (keys: string[], text: string) => {
        const { reveal } = own;
        if (!reveal || keys.length === 0) return addNotice({ status: 'error', content: text });
        const fields = fieldsOf(group);
        const names = keys.map((key) => shortLabel(key, fields)).join(', ');
        addNotice({
          status: 'error',
          content: `${text} ${names}.`,
          actions: [{ label: __('Show me', 'minpin'), onClick: () => reveal(keys[0]) }],
        });
      };

      // 1. Client checks of what changed.
      feedback.markTried(groupId);
      const errors = changedErrors(group, base, draft);
      const errorCount = Object.keys(errors).length;
      if (errorCount > 0) {
        noticeOfErrors(Object.keys(errors), checkFieldsMessage(errorCount));
        focusFirstInvalid();
        return false;
      }

      // 2. Nothing to send.
      const changed = editableChanged(group, base, draft);
      if (changed.length === 0) return true;

      // 3. The section may ask first (currency dialog).
      if (own.before && !(await own.before(changed, draft))) return false;

      const changes: SettingsValues = {};
      for (const key of changed) changes[key] = draft[key];

      busy.current = true;
      setSaving(true);
      try {
        // 4. Success.
        const saved = await mutation.mutateAsync({ groupId, changes, reveal: (sent) => secrets.reveal(groupId, sent) });
        secrets.forget(groupId);
        drafts.acceptSaved(groupId, saved, changes);
        feedback.reset(groupId);
        own.reset?.();
        const extra = own.after?.(saved, changed);
        /* translators: %s: the name of a settings section, e.g. "Booking". */
        const done = sprintf(__('%s settings saved.', 'minpin'), group.label);
        addNotice({ status: 'success', content: extra ? `${done} ${extra}` : done });
        return true;
      } catch (err) {
        // 5. What went wrong.
        const failure = readSettingsSaveError(err);
        if (failure.kind === 'invalid') {
          const count = Object.keys(failure.fieldErrors).length;
          feedback.setServerErrors(groupId, failure.fieldErrors);
          noticeOfErrors(Object.keys(failure.fieldErrors), count > 0 ? checkFieldsMessage(count) : failure.message);
          if (count > 0) focusFirstInvalid();
        } else if (failure.kind === 'not_saved') {
          const notSaved: Record<string, string> = {};
          for (const key of failure.keys) notSaved[key] = __('This wasn’t saved. Try again.', 'minpin');
          feedback.setServerErrors(groupId, notSaved);
          noticeOfErrors(failure.keys, __('Some settings were not saved.', 'minpin'));
          // Part of the keys were written: read the group back, keep the rest in the draft.
          try {
            const fresh = await refetchGroup(groupId);
            const savedChanges: SettingsValues = {};
            for (const key of changed) if (!failure.keys.includes(key)) savedChanges[key] = changes[key];
            drafts.acceptSaved(groupId, fresh, savedChanges);
            own.after?.(fresh, Object.keys(savedChanges));
          } catch {
            // The re-read failed too; the draft keeps every edit and the notice stands.
          }
        } else {
          addNotice({ status: 'error', content: failure.message });
        }
        return false;
      } finally {
        busy.current = false;
        setSaving(false);
      }
    },
    [groups, currentId, feedback, slots, secrets, addNotice, mutation, drafts, refetchGroup],
  );

  return { save, saving };
}

function checkFieldsMessage(count: number): string {
  return sprintf(
    /* translators: %d: how many fields have a problem. */
    _n('Check the highlighted field — nothing was saved.', 'Check %d highlighted fields — nothing was saved.', count, 'minpin'),
    count,
  );
}
