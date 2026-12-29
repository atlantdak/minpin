/**
 * SortMenu — the bookings toolbar's Sort button (round 2 Task 6).
 *
 * Maps to backend orderby/order params (id | date_created_gmt | status | total | visit_start).
 *
 * The trigger says the current sort in a few words ("Soonest first"); on a phone only its icon is
 * left, with a small brand dot while the sort differs from the default. The menu is a Popover (a bottom sheet on
 * phone) with "Sort by" and radio items.
 *
 * Last choice is persisted to localStorage key 'minpin.bookings.sort'.
 */
import React, { useEffect, useRef, useState } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { Popover } from '@web/components/overlay/Popover';
import { IconArrowUpDown, IconCheck } from '@web/components/ui/Icons';
import { useMediaQuery } from '@web/hooks/useMediaQuery';
import type { BookingFilterParams } from '../descriptor';

export type SortOption = {
  id: string;
  label: string;
  /** The same in the words that fit the button. */
  short: string;
  orderby: NonNullable<BookingFilterParams['orderby']>;
  order: 'asc' | 'desc';
};

// The sorts the bookings list offers; the first option is the default. Exported for
// resolveActiveSort's callers and tests.
export const SORT_OPTIONS: SortOption[] = [
  { id: 'date_desc', label: __('Date created — newest first', 'minpin'), short: __('Newest first', 'minpin'), orderby: 'date_created_gmt', order: 'desc' },
  { id: 'date_asc',  label: __('Date created — oldest first', 'minpin'), short: __('Oldest first', 'minpin'), orderby: 'date_created_gmt', order: 'asc' },
  { id: 'total_desc', label: __('Total — high to low', 'minpin'), short: __('Total — high to low', 'minpin'), orderby: 'total', order: 'desc' },
  { id: 'total_asc',  label: __('Total — low to high', 'minpin'), short: __('Total — low to high', 'minpin'), orderby: 'total', order: 'asc' },
  { id: 'status_asc', label: __('Status', 'minpin'), short: __('Status', 'minpin'), orderby: 'status', order: 'asc' },
  { id: 'visit_asc', label: __('Visit — soonest first', 'minpin'), short: __('Soonest first', 'minpin'), orderby: 'visit_start', order: 'asc' },
  { id: 'visit_desc', label: __('Visit — latest first', 'minpin'), short: __('Latest first', 'minpin'), orderby: 'visit_start', order: 'desc' },
];

type ActiveSort = Pick<SortOption, 'orderby' | 'order'>;

const STORAGE_KEY = 'minpin.bookings.sort';
const PHONE_QUERY = '(max-width: 767px)';

function loadSort(): string | null {
  try { return localStorage.getItem(STORAGE_KEY); } catch { return null; }
}
function saveSort(id: string) {
  try { localStorage.setItem(STORAGE_KEY, id); } catch { /* ignore */ }
}

/**
 * Resolves the sort SortMenu shows as active, and that the bookings list request
 * must use, with a single precedence:
 *   1. URL orderby/order, when they match a known option;
 *   2. else the open tab's own order (`preferred`: Upcoming starts with the soonest visit);
 *   3. else the choice saved in localStorage;
 *   4. else the default — newest first (date_created_gmt / desc).
 *
 * Extracted as a pure(-ish) helper so BookingsListPage can compute this exactly
 * once and hand the same {orderby, order} to both the list request and
 * SortMenu's currentOrderby/currentOrder — the two must never disagree. SortMenu
 * itself calls this too, so a standalone render (no props passed) resolves the
 * same way.
 */
export function resolveActiveSort(
  currentOrderby?: string,
  currentOrder?: string,
  preferred: ActiveSort | null = null,
): ActiveSort {
  const fromUrl = SORT_OPTIONS.find((o) => o.orderby === currentOrderby && o.order === currentOrder);
  if (fromUrl) return { orderby: fromUrl.orderby, order: fromUrl.order };
  if (preferred) return { orderby: preferred.orderby, order: preferred.order };
  const fromSaved = SORT_OPTIONS.find((o) => o.id === loadSort());
  if (fromSaved) return { orderby: fromSaved.orderby, order: fromSaved.order };
  return { orderby: SORT_OPTIONS[0].orderby, order: SORT_OPTIONS[0].order };
}

interface SortMenuProps {
  onSort: (sort: ActiveSort) => void;
  /** Current orderby value for active state display */
  currentOrderby?: string;
  /** Current order value for active state display */
  currentOrder?: string;
  /** The open tab's own order; a choice made there lasts for that list only. */
  preferred?: ActiveSort | null;
  disabled?: boolean;
}

export function SortMenu({ onSort, currentOrderby, currentOrder, preferred = null, disabled }: SortMenuProps) {
  const [open, setOpen] = useState(false);
  const triggerRef = useRef<HTMLButtonElement>(null);
  const menuRef = useRef<HTMLDivElement>(null);
  // The phone sheet already titles itself "Sort by" — no second title inside it.
  const isPhone = useMediaQuery(PHONE_QUERY);

  // Same precedence as the list request (resolveActiveSort), so the two can never disagree.
  const activeSort = resolveActiveSort(currentOrderby, currentOrder, preferred);
  const activeOpt = SORT_OPTIONS.find(
    (o) => o.orderby === activeSort.orderby && o.order === activeSort.order,
  ) ?? SORT_OPTIONS[0];
  const usual = preferred ?? SORT_OPTIONS[0];
  const isDefault = activeOpt.orderby === usual.orderby && activeOpt.order === usual.order;
  const triggerLabel = sprintf(__('Sort: %s', 'minpin'), activeOpt.label);

  // Opening moves focus to the checked option, so the keyboard starts inside the menu;
  // Escape closes it and returns focus to the trigger (Popover / the sheet's Dialog).
  useEffect(() => {
    if (!open) return;
    const raf = requestAnimationFrame(() => {
      menuRef.current?.querySelector<HTMLElement>('[role="menuitemradio"][aria-checked="true"]')?.focus();
    });
    return () => cancelAnimationFrame(raf);
  }, [open]);

  function close(): void {
    setOpen(false);
  }

  function handleSelect(opt: SortOption): void {
    if (!preferred) saveSort(opt.id);
    onSort({ orderby: opt.orderby, order: opt.order });
    triggerRef.current?.focus();
    setOpen(false);
  }

  /** Arrow keys (and Home/End) move between the options; Tab closes the menu. */
  function handleKeyDown(e: React.KeyboardEvent<HTMLDivElement>): void {
    if (e.key === 'Tab') {
      // Like Menu.tsx: no preventDefault and no refocus — the browser moves focus on by
      // itself, and the menu must not stay open behind it.
      close();
      return;
    }
    if (!['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(e.key)) return;
    const items = Array.from(menuRef.current?.querySelectorAll<HTMLElement>('[role="menuitemradio"]') ?? []);
    if (items.length === 0) return;
    e.preventDefault();
    const current = items.indexOf(document.activeElement as HTMLElement);
    let next = 0;
    if (e.key === 'End') next = items.length - 1;
    else if (e.key === 'ArrowDown') next = current < 0 ? 0 : (current + 1) % items.length;
    else if (e.key === 'ArrowUp') next = current <= 0 ? items.length - 1 : current - 1;
    items[next].focus();
  }

  return (
    <>
      <button
        ref={triggerRef}
        type="button"
        className="toolbar-btn sort-btn"
        aria-haspopup="menu"
        aria-expanded={open}
        aria-label={triggerLabel}
        title={triggerLabel}
        disabled={disabled}
        onClick={() => setOpen((v) => !v)}
      >
        <IconArrowUpDown size={16} />
        <span className="toolbar-btn__label">{activeOpt.short}</span>
        {!isDefault && <span className="toolbar-btn__dot" aria-hidden="true" />}
      </button>
      <Popover open={open} onClose={close} anchorRef={triggerRef} placement="bottom-start" label={__('Sort by', 'minpin')}>
        <div
          ref={menuRef}
          role="menu"
          aria-label={__('Sort by', 'minpin')}
          className="tb-menu"
          onKeyDown={handleKeyDown}
        >
          {!isPhone && (
            <div className="tb-menu__title" aria-hidden="true">
              {__('Sort by', 'minpin')}
            </div>
          )}
          {SORT_OPTIONS.map((opt) => {
            const isActive = opt.id === activeOpt.id;
            return (
              <button
                key={opt.id}
                type="button"
                role="menuitemradio"
                aria-checked={isActive}
                className="tb-menu__item"
                onClick={() => handleSelect(opt)}
              >
                <span className="tb-menu__text">
                  <span>{opt.label}</span>
                </span>
                {isActive && <IconCheck size={16} className="tb-menu__check" />}
              </button>
            );
          })}
        </div>
      </Popover>
    </>
  );
}
