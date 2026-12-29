// src/Frontend/AdminApp/web/components/overlay/Popover.tsx
//
// Anchored floating panel: menus, the notifications bell, filter popovers.
// Positions itself under its anchor (flipping above when there is no room
// below), closes on an outside pointerdown or Escape (both restore focus to
// the anchor, right there — not via a generic "on any close" effect: a
// consumer-driven close, such as Menu's Tab handling, must be free to let
// focus move on instead of being pulled back). On phone it hands off to
// Dialog's bottom sheet so touch targets stay finger-friendly — same
// content, different chrome.

import React, { useEffect, useLayoutEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { useMediaQuery } from '@web/hooks/useMediaQuery';
import { Dialog } from './Dialog';

export type PopoverPlacement = 'bottom-start' | 'bottom-end';

export interface PopoverProps {
  open: boolean;
  onClose: () => void;
  anchorRef: { current: HTMLElement | null };
  placement?: PopoverPlacement;
  children: React.ReactNode;
  /** Accessible label for the panel, and the phone sheet's title. */
  label: string;
  /**
   * Desktop only: also close once keyboard focus moves somewhere outside both the panel and
   * its anchor (Tab past the last control) — for panels that are not a role="menu" handling
   * Tab themselves. Focus is left where it went.
   */
  closeOnFocusOut?: boolean;
}

const PHONE_QUERY = '(max-width: 767px)';
/** Smallest gap between the panel and the window's side, px. */
const EDGE = 8;

/** Same rationale as Dialog's: portal into the SPA root so scoped styles and
 * theme tokens apply, falling back to <body> in standalone component tests. */
function getPortalRoot(): Element {
  return document.querySelector('.minpin-app') ?? document.body;
}

export function Popover({
  open,
  onClose,
  anchorRef,
  placement = 'bottom-start',
  children,
  label,
  closeOnFocusOut = false,
}: PopoverProps) {
  const panelRef = useRef<HTMLDivElement>(null);
  const isPhone = useMediaQuery(PHONE_QUERY);
  const [style, setStyle] = useState<React.CSSProperties>({ position: 'fixed', top: 0, left: 0 });

  // Position under the anchor; flip above it when the viewport has less room
  // below than the panel needs (and more room above than below).
  useLayoutEffect(() => {
    if (!open || isPhone) return;
    const anchor = anchorRef.current;
    if (!anchor) return;

    const place = () => {
      const anchorRect = anchor.getBoundingClientRect();
      const panelHeight = panelRef.current?.offsetHeight ?? 0;
      const spaceBelow = window.innerHeight - anchorRect.bottom;
      const spaceAbove = anchorRect.top;
      const flip = spaceBelow < panelHeight && spaceAbove > spaceBelow;

      const next: React.CSSProperties = { position: 'fixed', minWidth: anchorRect.width };
      if (flip) {
        next.bottom = window.innerHeight - anchorRect.top + 4;
      } else {
        next.top = anchorRect.bottom + 4;
      }
      if (placement === 'bottom-end') {
        next.right = window.innerWidth - anchorRect.right;
      } else {
        // Stay EDGE away from the window's right side; never past its left one.
        const panelWidth = panelRef.current?.offsetWidth ?? 0;
        next.left = Math.max(EDGE, Math.min(anchorRect.left, window.innerWidth - panelWidth - EDGE));
      }
      setStyle(next);
    };

    place();
    window.addEventListener('resize', place);
    window.addEventListener('scroll', place, true);
    return () => {
      window.removeEventListener('resize', place);
      window.removeEventListener('scroll', place, true);
    };
  }, [open, isPhone, anchorRef, placement]);

  // Outside pointerdown closes and returns focus to the anchor — this is
  // Popover's OWN dismissal path (the user clicked away), distinct from a
  // consumer closing it for some other reason (Menu selecting an item, or
  // Tab moving focus on), which is not this Popover's business to refocus.
  useEffect(() => {
    if (!open || isPhone) return;
    const onPointerDown = (e: PointerEvent) => {
      const target = e.target as Node;
      if (panelRef.current?.contains(target)) return;
      if (anchorRef.current?.contains(target)) return;
      onClose();
      anchorRef.current?.focus();
    };
    document.addEventListener('pointerdown', onPointerDown);
    return () => document.removeEventListener('pointerdown', onPointerDown);
  }, [open, isPhone, onClose, anchorRef]);

  // Opened with the mouse, the panel does not hold the focus, so its own Escape handler hears
  // nothing. Caught on the way down: a dialog around the anchor must not close along with it.
  useEffect(() => {
    if (!open || isPhone) return;
    const onEscape = (e: KeyboardEvent) => {
      if (e.key !== 'Escape' || !(e.target instanceof Element) || panelRef.current?.contains(e.target)) return;
      const dialog = e.target.closest('.dialog');
      if (dialog && !dialog.contains(anchorRef.current)) return; // a dialog above this panel
      e.preventDefault();
      e.stopPropagation();
      onClose();
      anchorRef.current?.focus();
    };
    document.addEventListener('keydown', onEscape, true);
    return () => document.removeEventListener('keydown', onEscape, true);
  }, [open, isPhone, onClose, anchorRef]);

  // closeOnFocusOut: focus left for somewhere outside the panel and the anchor (Tab past the
  // last control) — close, leaving focus where it went. A null relatedTarget is ignored: focus
  // went nowhere, e.g. a click on the panel's non-focusable area, a button the browser doesn't
  // focus on click, or the focused control was removed — a real click away is the pointerdown path.
  // Listens on document and reads panelRef at event time, like the pointerdown path.
  useEffect(() => {
    if (!open || isPhone || !closeOnFocusOut) return;
    const onFocusOut = (e: FocusEvent) => {
      const panel = panelRef.current;
      if (!panel || !panel.contains(e.target as Node)) return;
      const next = e.relatedTarget as Node | null;
      if (next === null) return;
      if (panel.contains(next) || anchorRef.current?.contains(next)) return;
      onClose();
    };
    document.addEventListener('focusout', onFocusOut);
    return () => document.removeEventListener('focusout', onFocusOut);
  }, [open, isPhone, closeOnFocusOut, onClose, anchorRef]);

  if (!open) return null;

  if (isPhone) {
    return (
      <Dialog open={open} onClose={onClose} title={label} size="sm" returnFocusRef={anchorRef}>
        {children}
      </Dialog>
    );
  }

  // Escape is Popover's other own dismissal path — also refocuses the
  // anchor. (A consumer-driven close, e.g. Menu's Tab handling, does not go
  // through here and is free to leave focus wherever it lands next.)
  const onKeyDown = (e: React.KeyboardEvent) => {
    if (e.key === 'Escape') {
      e.preventDefault();
      onClose();
      anchorRef.current?.focus();
    }
  };

  return createPortal(
    <div
      ref={panelRef}
      className={`popover popover--${placement}`}
      style={style}
      aria-label={label}
      onKeyDown={onKeyDown}
    >
      {children}
    </div>,
    getPortalRoot(),
  );
}
