// src/Frontend/AdminApp/web/components/overlay/Dialog.tsx
//
// Shared modal primitive: a centred panel on desktop/tablet, a bottom sheet
// on phone (< 768px) — same component, same markup, CSS media queries alone
// change the presentation. Used directly for confirmations (ConfirmDialog,
// HardDeleteDialog) and as the base of the command palette (⌘K) and the
// bookings filter sheet in later tasks.

import React, { useEffect, useRef } from 'react';
import { createPortal } from 'react-dom';
import { __ } from '@wordpress/i18n';
import { IconX } from '@web/components/ui/Icons';
import { useFocusTrap } from './useFocusTrap';

export interface DialogProps {
  open: boolean;
  onClose: () => void;
  title: string;
  description?: React.ReactNode;
  children?: React.ReactNode;
  footer?: React.ReactNode;
  size?: 'sm' | 'md' | 'lg';
  initialFocusRef?: { current: HTMLElement | null };
  /** The control that opened the dialog; focus returns to it (see useFocusTrap). */
  returnFocusRef?: { current: HTMLElement | null };
  /** Scrim click closes the dialog. Defaults to true. */
  closeOnScrim?: boolean;
  /**
   * 'palette' (the command palette, ⌘K): no visible title row — the palette
   * puts its own close button beside the field. `title` still renders, just visually hidden, so `role="dialog"`
   * keeps its accessible name. Anchored near the top of the viewport instead
   * of vertically centred (see admin-spa.css `.dialog--palette`), so a
   * growing/shrinking result list doesn't make the whole dialog jump. The
   * body drops its own padding — a palette's content (search row + results
   * list) supplies its own, per the design brief's exact spacing.
   * Every other caller keeps the default title bar + close button.
   */
  variant?: 'default' | 'palette';
  /** A toned badge before the title (e.g. a warning triangle). */
  icon?: React.ReactNode;
  /** Colour role of the icon badge. Defaults to 'info'. */
  tone?: 'info' | 'warning' | 'error';
  /** The × in the title row. Defaults to true; Escape and the scrim still close. */
  showClose?: boolean;
}

/** Portal target: the SPA's own root, so component styles and theme tokens
 * (both scoped under `.minpin-app`) apply to the portaled content. Falls back
 * to <body> so standalone component tests (no full shell mounted) still
 * render and query the dialog. */
function getPortalRoot(): Element {
  return document.querySelector('.minpin-app') ?? document.body;
}

let dialogSeq = 0;

export function Dialog({
  open,
  onClose,
  title,
  description,
  children,
  footer,
  size = 'md',
  initialFocusRef,
  returnFocusRef,
  closeOnScrim = true,
  variant = 'default',
  icon,
  tone = 'info',
  showClose = true,
}: DialogProps) {
  const panelRef = useRef<HTMLDivElement>(null);
  const idRef = useRef(`minpin-dialog-${(dialogSeq += 1)}`);
  const titleId = `${idRef.current}-title`;
  const descId = `${idRef.current}-desc`;

  const { onKeyDown } = useFocusTrap({
    active: open,
    containerRef: panelRef,
    initialFocusRef,
    returnFocusRef,
    onEscape: onClose,
  });

  // Locks `.app-main__scroll` (the SPA's own scroller) while a dialog is
  // open — the document itself never scrolls (see the double-scrollbar
  // guard in admin-spa.css), so that is the one element that needs locking.
  useEffect(() => {
    if (!open) return;
    const scroller = document.querySelector<HTMLElement>('.app-main__scroll');
    if (!scroller) return;
    const previousOverflow = scroller.style.overflow;
    scroller.style.overflow = 'hidden';
    return () => {
      scroller.style.overflow = previousOverflow;
    };
  }, [open]);

  if (!open) return null;

  return createPortal(
    <div
      className="dialog-scrim"
      onClick={(e) => {
        if (closeOnScrim && e.target === e.currentTarget) onClose();
      }}
    >
      <div
        ref={panelRef}
        className={`dialog dialog--${size}${variant === 'palette' ? ' dialog--palette' : ''}${icon && variant !== 'palette' ? ' dialog--with-icon' : ''}`}
        role="dialog"
        aria-modal="true"
        aria-labelledby={titleId}
        aria-describedby={description ? descId : undefined}
        onKeyDown={onKeyDown}
      >
        <div className="dialog__grab-handle" aria-hidden="true" />
        {variant === 'palette' ? (
          // Accessible name only: the palette's own row holds the close button.
          <h2 id={titleId} className="visually-hidden">{title}</h2>
        ) : (
          <div className="dialog__header">
            {icon ? (
              <span className={`dialog__icon dialog__icon--${tone}`} aria-hidden="true">{icon}</span>
            ) : null}
            <h2 id={titleId} className="dialog__title">{title}</h2>
            {showClose ? (
              <button
                type="button"
                className="dialog__close"
                aria-label={__('Close', 'minpin')}
                onClick={onClose}
              >
                <IconX size={18} />
              </button>
            ) : null}
          </div>
        )}
        {description && (
          <div id={descId} className="dialog__description">{description}</div>
        )}
        <div className={`dialog__body${variant === 'palette' ? ' dialog__body--palette' : ''}`}>{children}</div>
        {footer && <div className="dialog__footer">{footer}</div>}
      </div>
    </div>,
    getPortalRoot(),
  );
}
