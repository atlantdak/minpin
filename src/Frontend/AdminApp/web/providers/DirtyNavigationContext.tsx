/**
 * DirtyNavigationContext — minimal navigate-away guard (P1-2 fix).
 *
 * Pattern: BookingDetailView calls registerGuard(fn) while dirty.
 * Callers (e.g. BookingsListPage.openDetail) call requestNavigation(callback)
 * which either invokes the callback immediately (no guard active) or defers to
 * the guard's Promise (which resolves true when user confirms discard, false to cancel).
 *
 * The browser's Back button asks the same guard (router/leaveGuard).
 * A page with a form needs only useUnsavedChanges(isDirty).
 */

import React, { createContext, useContext, useEffect, useRef, useState } from 'react';
import { __ } from '@wordpress/i18n';
import { ConfirmDialog } from '@web/components/feedback/ConfirmDialog';
import { leaveGuard } from '@web/router/leaveGuard';

/** Guard function: resolves true = ok to navigate, false = cancel navigation. */
type GuardFn = () => Promise<boolean>;

interface DirtyNavCtx {
  /** Register a navigation guard. Returns an unregister callback. */
  registerGuard: (fn: GuardFn) => () => void;
  /**
   * Request navigation. If a guard is registered, awaits its result.
   * Invokes `proceed` only when the guard (or its absence) allows it.
   */
  requestNavigation: (proceed: () => void) => void;
  /**
   * Declare whether there are unsaved changes. Drives the browser-level
   * `beforeunload` prompt (tab close / refresh / hard external navigation),
   * which the in-app `requestNavigation` guard cannot cover.
   */
  setDirty: (dirty: boolean) => void;
  /** Asks in the shared "unsaved changes" dialog. */
  askToLeave: GuardFn;
}

const Ctx = createContext<DirtyNavCtx | null>(null);

export function DirtyNavigationProvider({ children }: { children: React.ReactNode }) {
  // Several parts of a page may be unsaved at once; the newest one asks.
  const guards = useRef<GuardFn[]>([]);
  const [asking, setAsking] = useState(false);
  const answer = useRef<(leave: boolean) => void>(() => {});

  const askToLeave: GuardFn = () => new Promise<boolean>((resolve) => {
    answer.current(false);
    answer.current = resolve;
    setAsking(true);
  });
  const reply = (leave: boolean) => {
    setAsking(false);
    answer.current(leave);
  };

  const registerGuard: DirtyNavCtx['registerGuard'] = (fn) => {
    guards.current = [...guards.current, fn];
    leaveGuard.current = requestNavigation;
    return () => {
      guards.current = guards.current.filter((g) => g !== fn);
      if (guards.current.length === 0) leaveGuard.current = null;
    };
  };

  const requestNavigation: DirtyNavCtx['requestNavigation'] = (proceed) => {
    const guard = guards.current[guards.current.length - 1];
    if (!guard) {
      proceed();
      return;
    }
    guard().then((ok) => {
      if (ok) proceed();
    });
  };

  const setDirty: DirtyNavCtx['setDirty'] = (dirty) => {
    if (typeof window === 'undefined') return;
    if (dirty) {
      window.onbeforeunload = (e: BeforeUnloadEvent) => {
        e.preventDefault();
        // Legacy browsers require returnValue to be set to trigger the prompt.
        e.returnValue = '';
        return '';
      };
    } else if (window.onbeforeunload) {
      window.onbeforeunload = null;
    }
  };

  return (
    <Ctx.Provider value={{ registerGuard, requestNavigation, setDirty, askToLeave }}>
      {children}
      <ConfirmDialog
        isOpen={asking}
        title={__('Leave without saving?', 'minpin')}
        message={__('The changes on this page are not saved.', 'minpin')}
        warning={null}
        confirmLabel={__('Leave', 'minpin')}
        cancelLabel={__('Keep editing', 'minpin')}
        destructive
        onConfirm={() => reply(true)}
        onCancel={() => reply(false)}
      />
    </Ctx.Provider>
  );
}

const NO_OP_CTX: DirtyNavCtx = {
  registerGuard: () => () => {},
  requestNavigation: (proceed) => proceed(),
  setDirty: () => {},
  askToLeave: () => Promise.resolve(true),
};

/**
 * Returns the context or a no-op fallback when used outside a provider.
 * The fallback allows BookingDetailView to work in isolation (e.g. tests)
 * without requiring a DirtyNavigationProvider wrapper.
 */
export function useDirtyNavigation(): DirtyNavCtx {
  return useContext(Ctx) ?? NO_OP_CTX;
}

/** Asks before unsaved changes are lost: a link, the Back button, a closed or reloaded tab. */
export function useUnsavedChanges(dirty: boolean): void {
  const ctx = useDirtyNavigation();
  const latest = useRef(ctx);
  latest.current = ctx;

  useEffect(() => {
    if (!dirty) return undefined;
    const unregister = latest.current.registerGuard(() => latest.current.askToLeave());
    const onUnload = (e: BeforeUnloadEvent) => {
      e.preventDefault();
      e.returnValue = '';
    };
    window.addEventListener('beforeunload', onUnload);
    return () => {
      unregister();
      window.removeEventListener('beforeunload', onUnload);
    };
  }, [dirty]);
}
