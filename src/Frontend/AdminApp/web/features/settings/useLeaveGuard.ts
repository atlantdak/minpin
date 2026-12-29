// Leaving the settings screen with unsaved changes. While any section has
// edits, the browser asks on tab close (`beforeunload`) and in-app navigation
// (links, crumbs, the menu, ⌘K, the bell, section items) waits for the
// "Save your changes to …?" dialog. Moving between sections while the open
// one is clean skips the guard (SettingsNav) — the other drafts stay in memory.
// Known limit: the browser's Back/Forward (`popstate`) is not guarded — the
// router has no hook for it; drafts survive it, and leaving the screen still asks.
import { useCallback, useEffect, useRef, useState } from 'react';
import { useDirtyNavigation } from '@web/providers/DirtyNavigationContext';

interface Pending {
  groupId: string;
  resolve: (ok: boolean) => void;
}

export interface LeaveGuardDeps {
  /** Groups with unsaved edits. */
  dirtyGroups: string[];
  /** The open group — asked about first when it has edits. */
  currentId: string | null;
  discardGroup: (groupId: string) => void;
  save: (groupId: string) => Promise<boolean>;
}

export interface LeaveGuard {
  /** The group the dialog asks about; null while the dialog is closed. */
  leavingGroupId: string | null;
  stay: () => void;
  discardAndGo: () => void;
  saveAndGo: () => Promise<void>;
}

export function useLeaveGuard({ dirtyGroups, currentId, discardGroup, save }: LeaveGuardDeps): LeaveGuard {
  const { registerGuard, setDirty } = useDirtyNavigation();
  const [pending, setPending] = useState<Pending | null>(null);
  const pendingRef = useRef<Pending | null>(null);
  pendingRef.current = pending;

  const dirty = dirtyGroups.length > 0;
  const pickRef = useRef<() => string | null>(() => null);
  pickRef.current = () => (currentId && dirtyGroups.includes(currentId) ? currentId : dirtyGroups[0] ?? null);

  useEffect(() => {
    setDirty(dirty);
    return () => setDirty(false);
  }, [dirty, setDirty]);

  useEffect(() => {
    if (!dirty) return undefined;
    return registerGuard(
      () =>
        new Promise<boolean>((resolve) => {
          const groupId = pickRef.current();
          if (!groupId) {
            resolve(true);
            return;
          }
          // A second request while the dialog is open replaces the first one.
          pendingRef.current?.resolve(false);
          const next = { groupId, resolve };
          pendingRef.current = next;
          setPending(next);
        }),
    );
  }, [dirty, registerGuard]);

  const close = (): Pending | null => {
    const current = pendingRef.current;
    pendingRef.current = null;
    setPending(null);
    return current;
  };

  const stay = useCallback(() => {
    close()?.resolve(false);
  }, []);

  const discardAndGo = useCallback(() => {
    const current = close();
    if (!current) return;
    discardGroup(current.groupId);
    current.resolve(true);
  }, [discardGroup]);

  const saveAndGo = useCallback(async () => {
    // Close first: saving may open the section's own dialog (currency), and
    // only one dialog is open at a time. The navigation waits for the save.
    const current = close();
    if (!current) return;
    current.resolve(await save(current.groupId));
  }, [save]);

  return { leavingGroupId: pending?.groupId ?? null, stay, discardAndGo, saveAndGo };
}
