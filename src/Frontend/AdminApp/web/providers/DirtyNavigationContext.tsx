/**
 * DirtyNavigationContext — minimal navigate-away guard (P1-2 fix).
 *
 * Pattern: BookingDetailView calls registerGuard(fn) while dirty.
 * Callers (e.g. BookingsListPage.openDetail) call requestNavigation(callback)
 * which either invokes the callback immediately (no guard active) or defers to
 * the guard's Promise (which resolves true when user confirms discard, false to cancel).
 *
 * Kept intentionally small (<60 LOC). No external dependencies.
 */

import React, { createContext, useContext, useRef } from 'react';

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
}

const Ctx = createContext<DirtyNavCtx | null>(null);

export function DirtyNavigationProvider({ children }: { children: React.ReactNode }) {
  const guardRef = useRef<GuardFn | null>(null);

  const registerGuard: DirtyNavCtx['registerGuard'] = (fn) => {
    guardRef.current = fn;
    return () => {
      if (guardRef.current === fn) {
        guardRef.current = null;
      }
    };
  };

  const requestNavigation: DirtyNavCtx['requestNavigation'] = (proceed) => {
    const guard = guardRef.current;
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
    <Ctx.Provider value={{ registerGuard, requestNavigation, setDirty }}>
      {children}
    </Ctx.Provider>
  );
}

const NO_OP_CTX: DirtyNavCtx = {
  registerGuard: () => () => {},
  requestNavigation: (proceed) => proceed(),
  setDirty: () => {},
};

/**
 * Returns the context or a no-op fallback when used outside a provider.
 * The fallback allows BookingDetailView to work in isolation (e.g. tests)
 * without requiring a DirtyNavigationProvider wrapper.
 */
export function useDirtyNavigation(): DirtyNavCtx {
  return useContext(Ctx) ?? NO_OP_CTX;
}
