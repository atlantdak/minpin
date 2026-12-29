// src/Frontend/AdminApp/web/features/bookings/filters/FiltersControl.tsx
//
// Round 2 Task 5: ONE "Filters" toolbar button with a badge counting chosen
// values (countFilterValues, Task 3), opening ONE panel — a popover on
// desktop/tablet, a bottom sheet on phone. Replaces the separate Status
// dropdown (StatusMultiSelect), the old advanced-filters popover
// (FiltersPopover) and the phone filter sheet (BookingsFilterSheet).
//
// Decides the surface itself (rather than letting the shared Popover fall
// back to a Dialog on phone) because the two surfaces need different
// footers: the popover's own muted "N of M bookings" footer (FiltersPanel
// renders it inline) vs. the sheet's outline "Clear all" + primary
// "Show N bookings" pair, which only Dialog's `footer` prop can carry.
import React, { useEffect, useRef, useState } from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Popover } from '@web/components/overlay/Popover';
import { Dialog } from '@web/components/overlay/Dialog';
import { Button } from '@web/components/ui/Button';
import { IconFilter } from '@web/components/ui/Icons';
import { useMediaQuery } from '@web/hooks/useMediaQuery';
import { FOCUSABLE_SELECTOR } from '@web/components/overlay/useFocusTrap';
import { countFilterValues } from './bookingPresets';
import { FiltersPanel } from './FiltersPanel';
import type { BookingFilterParams } from '../descriptor';

export interface FiltersControlProps {
  value: BookingFilterParams;
  /** The number on the button; the open tab's own filters are not counted there. */
  count?: number;
  onChange: (patch: Partial<BookingFilterParams>) => void;
  onClearAll: () => void;
  resultCount: number | null;
  totalCount: number | null;
  disabled?: boolean;
  /** Optional ref to the "Filters" button — the page moves focus there when the last applied chip goes. */
  triggerRef?: { current: HTMLButtonElement | null };
}

const PHONE_QUERY = '(max-width: 767px)';

export function FiltersControl({
  value,
  count = countFilterValues(value),
  onChange,
  onClearAll,
  resultCount,
  totalCount,
  disabled,
  triggerRef,
}: FiltersControlProps) {
  const [open, setOpen] = useState(false);
  const ownTriggerRef = useRef<HTMLButtonElement>(null);
  const anchorRef = triggerRef ?? ownTriggerRef;
  const panelRef = useRef<HTMLDivElement>(null);
  const isPhone = useMediaQuery(PHONE_QUERY);

  // "Clear all" (either surface) also drops FiltersPanel's own local UI
  // state (Visit date's "just clicked Custom range" flag, the Amount
  // fields' in-progress typed text) — remounting it is simpler and more
  // certain than plumbing individual resets through two different footers
  // (this component's phone Dialog footer vs. FiltersPanel's own popover
  // footer), and it doubles as "start clean" for every other local state
  // this panel might grow later.
  const [resetKey, setResetKey] = useState(0);

  function handleClearAll(): void {
    setResetKey((k) => k + 1);
    onClearAll();
  }

  function close(): void {
    setOpen(false);
  }

  // Moves focus into the popover once it opens — the checked Visit-date
  // radio, else the panel's first focusable control — so Tab starts inside
  // it instead of walking the rest of the page first. Escape then closes
  // and returns focus to the trigger via Popover's own handling, which
  // fires once focus is anywhere inside its DOM subtree.
  useEffect(() => {
    if (!open || isPhone) return;
    const raf = requestAnimationFrame(() => {
      const panel = panelRef.current;
      if (!panel) return;
      const checkedRadio = panel.querySelector<HTMLElement>('[role="radio"][aria-checked="true"]');
      const target = checkedRadio ?? panel.querySelector<HTMLElement>(FOCUSABLE_SELECTOR);
      target?.focus();
    });
    return () => cancelAnimationFrame(raf);
  }, [open, isPhone]);

  const trigger = (
    <button
      ref={anchorRef}
      type="button"
      className={['filters-btn', count > 0 ? 'is-on' : ''].filter(Boolean).join(' ')}
      aria-haspopup="dialog"
      aria-expanded={open}
      aria-label={count > 0 ? sprintf(__('Filters, %d selected', 'minpin'), count) : __('Filters', 'minpin')}
      disabled={disabled}
      onClick={() => setOpen((v) => !v)}
    >
      <IconFilter size={16} aria-hidden={true} />
      <span className="filters-btn__label">{__('Filters', 'minpin')}</span>
      {count > 0 && <span className="filters-btn__badge" aria-hidden="true">{count}</span>}
    </button>
  );

  if (isPhone) {
    const showLabel = resultCount === null
      ? __('Show bookings', 'minpin')
      : sprintf(_n('Show %d booking', 'Show %d bookings', resultCount, 'minpin'), resultCount);

    return (
      <>
        {trigger}
        <Dialog
          open={open}
          onClose={close}
          title={__('Filters', 'minpin')}
          footer={
            <>
              <Button variant="outline" onClick={handleClearAll} disabled={count === 0}>
                {__('Clear all', 'minpin')}
              </Button>
              <Button variant="primary" onClick={close}>
                {showLabel}
              </Button>
            </>
          }
        >
          <FiltersPanel
            key={resetKey}
            value={value}
            onChange={onChange}
            onClearAll={handleClearAll}
            resultCount={resultCount}
            totalCount={totalCount}
            variant="sheet"
          />
        </Dialog>
      </>
    );
  }

  return (
    <>
      {trigger}
      <Popover
        open={open}
        onClose={close}
        anchorRef={anchorRef}
        placement="bottom-start"
        label={__('Filters', 'minpin')}
        closeOnFocusOut
      >
        <FiltersPanel
          key={resetKey}
          panelRef={panelRef}
          value={value}
          onChange={onChange}
          onClearAll={handleClearAll}
          resultCount={resultCount}
          totalCount={totalCount}
          variant="popover"
        />
      </Popover>
    </>
  );
}
