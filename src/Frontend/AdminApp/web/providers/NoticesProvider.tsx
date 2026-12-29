// src/Frontend/AdminApp/web/providers/NoticesProvider.tsx
import React, { createContext, useContext, useState, useCallback, useEffect, useRef } from 'react';
import { createPortal } from 'react-dom';
import { __ } from '@wordpress/i18n';
import { IconCheckCircle2, IconAlertCircle, IconAlertTriangle, IconInfo, IconX } from '@web/components/ui/Icons';

export type NoticeStatus = 'success' | 'error' | 'warning' | 'info';

export interface NoticeAction {
  label: string;
  onClick: () => void;
}

interface AppNotice {
  id: string;
  status: NoticeStatus;
  content: string;
  actions?: NoticeAction[];
}

export interface AddNoticeObject {
  status: NoticeStatus;
  content: string;
  actions?: NoticeAction[];
}

let nextId = 0;

/** Success/info/warning clear themselves; an error stays put until the
 * owner dismisses it or uses its action — a red card that vanishes on its
 * own is as bad as one that never explains what happened. */
const AUTO_DISMISS_MS = 5000;

/** Card stack cap. Beyond this we start evicting — oldest non-error first
 * so an error never gets silently pushed off by a run of success toasts;
 * only when every card left is an error do we drop the oldest of those. */
const MAX_VISIBLE_NOTICES = 4;

const STATUS_ICON: Record<NoticeStatus, typeof IconCheckCircle2> = {
  success: IconCheckCircle2,
  error: IconAlertCircle,
  warning: IconAlertTriangle,
  info: IconInfo,
};

function useNotices() {
  const [notices, setNotices] = useState<AppNotice[]>([]);
  const timersRef = useRef<Map<string, ReturnType<typeof setTimeout>>>(new Map());

  const clearNoticeTimer = useCallback((id: string) => {
    const timer = timersRef.current.get(id);
    if (timer) {
      clearTimeout(timer);
      timersRef.current.delete(id);
    }
  }, []);

  const removeNotice = useCallback(
    (id: string) => {
      setNotices((prev) => prev.filter((n) => n.id !== id));
      clearNoticeTimer(id);
    },
    [clearNoticeTimer],
  );

  const addNotice = useCallback(
    (statusOrObj: NoticeStatus | AddNoticeObject, content?: string) => {
      const id = String(++nextId);
      const notice: AppNotice =
        typeof statusOrObj === 'object'
          ? { id, ...statusOrObj }
          : { id, status: statusOrObj, content: content ?? '' };

      setNotices((prev) => {
        const next = [...prev, notice];
        if (next.length <= MAX_VISIBLE_NOTICES) return next;
        const oldestNonError = next.findIndex((n) => n.status !== 'error');
        const dropIndex = oldestNonError === -1 ? 0 : oldestNonError;
        clearNoticeTimer(next[dropIndex].id);
        return next.filter((_, i) => i !== dropIndex);
      });

      if (notice.status !== 'error') {
        const timer = setTimeout(() => removeNotice(id), AUTO_DISMISS_MS);
        timersRef.current.set(id, timer);
      }
    },
    [removeNotice, clearNoticeTimer],
  );

  useEffect(() => {
    const timers = timersRef.current;
    return () => {
      timers.forEach((timer) => clearTimeout(timer));
    };
  }, []);

  return { notices, addNotice, removeNotice };
}

/** Portal target: the SPA's own root (same choice as Dialog.getPortalRoot),
 * so the stack's tokens and theme apply. Falls back to <body> for
 * standalone component tests that never mount the full shell. */
function getPortalRoot(): Element {
  return document.querySelector('.minpin-app') ?? document.body;
}

/** How much of the bottom edge is taken: the pinned page-footer slot
 * (.app-main__footer, e.g. the bookings batch-actions bar) and the phone's tab
 * bar, so the stack can lift above both. Measured rather than matched with
 * :empty/:has() — a React portal into the footer slot can leave the node
 * non-:empty in ways :empty doesn't reliably see through. The scroll area is
 * watched too: it changes size whenever the tab bar comes or goes. */
function useFooterOffset(): number {
  const [offset, setOffset] = useState(0);

  useEffect(() => {
    const footer = document.querySelector<HTMLElement>('.app-main__footer');
    if (!footer) return;

    const update = () =>
      setOffset(footer.offsetHeight + (document.querySelector<HTMLElement>('.app-tabs')?.offsetHeight ?? 0));
    update();

    if (typeof ResizeObserver === 'undefined') return;
    const observer = new ResizeObserver(update);
    observer.observe(footer);
    const scroller = document.querySelector('.app-main__scroll');
    if (scroller) observer.observe(scroller);
    return () => observer.disconnect();
  }, []);

  return offset;
}

/**
 * True once this provider's own effects have run — by then its children (AppShell, which renders
 * `.minpin-app`) have committed, so the portal root below is the SPA root, not a <body> fallback.
 */
function useMountedFlag(): boolean {
  const [mounted, setMounted] = useState(false);
  useEffect(() => setMounted(true), []);
  return mounted;
}

interface NoticesContextValue {
  addNotice: (statusOrObj: NoticeStatus | AddNoticeObject, content?: string) => void;
}

const NoticesContext = createContext<NoticesContextValue | null>(null);

export function useAppNotices() {
  const ctx = useContext(NoticesContext);
  if (!ctx) throw new Error('useAppNotices must be used within NoticesProvider');
  return ctx;
}

/**
 * useOptionalAppNotices — returns null when used outside NoticesProvider.
 * Use in components that may be rendered in tests without the provider.
 */
export function useOptionalAppNotices(): NoticesContextValue | null {
  return useContext(NoticesContext);
}

export function NoticesProvider({ children }: { children: React.ReactNode }) {
  const { notices, addNotice, removeNotice } = useNotices();
  const footerOffset = useFooterOffset();
  const mounted = useMountedFlag();

  return (
    <NoticesContext.Provider value={{ addNotice }}>
      {/* Screen readers: a live region inserted together with its text is often ignored, so the
          two regions stay mounted from the moment the shell is up, and each notice's text is added
          INTO them — an addition to an existing region is what gets announced (dismissing only
          removes a node, which isn't read). Errors interrupt (assertive); the rest waits (polite).
          The visual cards below carry no live role, so nothing is announced twice. */}
      {mounted &&
        createPortal(
          <>
            <div className="visually-hidden" role="status" aria-live="polite">
              {notices
                .filter((n) => n.status !== 'error')
                .map((n) => (
                  <div key={n.id}>{n.content}</div>
                ))}
            </div>
            <div className="visually-hidden" role="alert" aria-live="assertive">
              {notices
                .filter((n) => n.status === 'error')
                .map((n) => (
                  <div key={n.id}>{n.content}</div>
                ))}
            </div>
          </>,
          getPortalRoot(),
        )}
      {/* The cards portal only once there is something to show — .minpin-app is a descendant of
          this provider (AppShell mounts it further down the tree), so by the time an action calls
          addNotice() the shell has committed. */}
      {notices.length > 0 &&
        createPortal(
          <div className="toasts" style={{ '--toast-offset': `${footerOffset}px` } as React.CSSProperties}>
            {notices.map((n: AppNotice) => {
              const Icon = STATUS_ICON[n.status];
              return (
                <div key={n.id} className={`toast toast--${n.status}`}>
                  <span className="toast__ic">
                    <Icon size={18} />
                  </span>
                  <div className="toast__body">
                    {n.content}
                    {n.actions && n.actions.length > 0 && (
                      <span className="toast__actions">
                        {n.actions.map((action, idx) => (
                          <button
                            key={idx}
                            type="button"
                            className="toast__act"
                            onClick={() => {
                              action.onClick();
                              removeNotice(n.id);
                            }}
                          >
                            {action.label}
                          </button>
                        ))}
                      </span>
                    )}
                  </div>
                  <button
                    type="button"
                    className="toast__x"
                    aria-label={__('Dismiss', 'minpin')}
                    onClick={() => removeNotice(n.id)}
                  >
                    <IconX size={16} />
                  </button>
                </div>
              );
            })}
          </div>,
          getPortalRoot(),
        )}
      {children}
    </NoticesContext.Provider>
  );
}
