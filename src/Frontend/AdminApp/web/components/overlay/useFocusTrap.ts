// src/Frontend/AdminApp/web/components/overlay/useFocusTrap.ts
//
// Shared focus-trap behaviour for every modal-like surface (the mobile nav
// drawer, Dialog, and anything built on top of it): move focus in when the
// trap engages, wrap Tab/Shift+Tab at the trapped subtree's own edges so
// keyboard focus can never reach the page behind it, and restore focus to
// whatever had it before the trap engaged once it disengages.
//
// Extracted from AppSidebar.tsx (the mobile drawer's original focus-trap
// code) rather than duplicated — that component now consumes this hook too.

import { useEffect } from 'react';
import type { KeyboardEvent } from 'react';

/** Elements a focus trap can land on, inside the trapped subtree. */
export const FOCUSABLE_SELECTOR =
  'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

export interface UseFocusTrapOptions {
  /** Whether the trap is currently engaged (dialog/drawer open). */
  active: boolean;
  /** The trapped subtree — Tab wraps at its first/last focusable descendant. */
  containerRef: { current: HTMLElement | null };
  /** Focused first when the trap engages, instead of the first focusable descendant. */
  initialFocusRef?: { current: HTMLElement | null } | undefined;
  /**
   * Where focus goes back, when it is not simply the element focused on open:
   * Safari does not focus a button on click, so there the opener has to be named.
   */
  returnFocusRef?: { current: HTMLElement | null } | undefined;
  /** Called when Escape is pressed inside the trap. Does not close anything by itself. */
  onEscape?: () => void;
}

export interface FocusTrapHandlers {
  /** Attach to the trapped container's onKeyDown. */
  onKeyDown: (e: KeyboardEvent) => void;
}

/**
 * Traps focus inside `containerRef` while `active` is true. The caller is
 * responsible for actually rendering/hiding the trapped subtree; this hook
 * only manages where focus goes.
 */
export function useFocusTrap({
  active,
  containerRef,
  initialFocusRef,
  returnFocusRef,
  onEscape,
}: UseFocusTrapOptions): FocusTrapHandlers {
  useEffect(() => {
    if (!active) return;
    // Captured now: by the time the cleanup runs the subtree may be gone and
    // the refs reset to null.
    const container = containerRef.current;
    const opener = returnFocusRef?.current ?? (document.activeElement as HTMLElement | null);
    const target =
      initialFocusRef?.current ??
      container?.querySelector<HTMLElement>(FOCUSABLE_SELECTOR) ??
      null;
    target?.focus();

    // A cleanup, not an `active === false` branch: a surface that is unmounted
    // instead of being closed (a phone Popover drops its Dialog at once) must
    // give focus back too.
    return () => {
      // Reclaim focus only if it is still where this trap left it — inside
      // the container that just closed, or nowhere in particular (body or
      // null, e.g. jsdom/the browser blurring on removal). When another trap
      // already engaged in the same commit and moved focus into itself (a
      // ⌘K pick that opens a confirmation dialog, say), leave it there
      // instead of yanking it back to this trap's own opener.
      const activeEl = document.activeElement;
      const stillInsideClosing = container ? container.contains(activeEl) : false;
      const nowhereInParticular = activeEl === null || activeEl === document.body;
      if (stillInsideClosing || nowhereInParticular) opener?.focus();
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [active]);

  const onKeyDown = (e: KeyboardEvent) => {
    if (!active) return;

    if (e.key === 'Escape') {
      e.preventDefault();
      onEscape?.();
      return;
    }

    if (e.key !== 'Tab') return;
    const container = containerRef.current;
    if (!container) return;
    const focusable = Array.from(container.querySelectorAll<HTMLElement>(FOCUSABLE_SELECTOR));
    if (focusable.length === 0) return;
    const first = focusable[0];
    const last = focusable[focusable.length - 1];

    if (e.shiftKey) {
      if (document.activeElement === first) {
        e.preventDefault();
        last.focus();
      }
    } else if (document.activeElement === last) {
      e.preventDefault();
      first.focus();
    }
  };

  return { onKeyDown };
}
