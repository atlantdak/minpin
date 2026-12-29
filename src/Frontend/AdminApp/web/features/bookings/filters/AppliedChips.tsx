/**
 * AppliedChips — round 2 Task 6.
 *
 * What the list is filtered by, inline in the toolbar on wide panes: one brand
 * chip per group from appliedChipGroups() ("Status: Confirmed, Pending"), its ×
 * clearing that group's keys, then a muted "Clear all". Chips that don't fit
 * are hidden from the end (no "+N" — the Filters badge still counts every
 * value and the panel lists them all). Below the 1040px pane the whole group
 * is hidden by CSS. Renders nothing without chips.
 */
import React, { useLayoutEffect, useRef } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { IconX } from '@web/components/ui/Icons';
import type { AppliedChipGroup } from './bookingPresets';

export interface AppliedChipsProps {
  groups: AppliedChipGroup[];
  onRemove: (group: AppliedChipGroup) => void;
  onClearAll: () => void;
  disabled?: boolean;
  /**
   * Where focus goes when a chip's × removed the last chip (the group unmounts) — the page passes
   * the Filters button, so focus never drops to the page body.
   */
  fallbackFocusRef?: { current: HTMLElement | null };
}

/** Unhides every chip, then hides from the end until the rest fit the box. */
function fitChips(box: HTMLElement): void {
  // Hidden below the 1040px pane (display: none) — nothing to measure.
  if (box.offsetParent === null) return;
  const chips = Array.from(box.querySelectorAll<HTMLElement>('.applied-chip'));
  chips.forEach((chip) => {
    chip.hidden = false;
  });
  for (let i = chips.length - 1; i >= 0 && box.scrollWidth > box.clientWidth + 1; i -= 1) {
    chips[i].hidden = true;
  }
}

export function AppliedChips({ groups, onRemove, onClearAll, disabled, fallbackFocusRef }: AppliedChipsProps) {
  const boxRef = useRef<HTMLDivElement>(null);
  // Where focus goes after a chip's × removed it: the chip now at that index (or the last one).
  const focusIndexRef = useRef<number | null>(null);
  const signature = groups.map((group) => `${group.id}=${group.valueLabel}`).join('|');

  useLayoutEffect(() => {
    // A handoff belongs only to the render right after its ×, so it is consumed here every time —
    // a stale one must never pull focus onto chips that appear later (e.g. while the admin works
    // inside the open Filters panel).
    const focusIndex = focusIndexRef.current;
    focusIndexRef.current = null;

    const box = boxRef.current;
    if (!box) {
      // The × removed the last chip: the group is gone, focus goes to a control that stays.
      if (focusIndex !== null) fallbackFocusRef?.current?.focus();
      return;
    }
    fitChips(box);

    if (focusIndex !== null) {
      const buttons = Array.from(box.querySelectorAll<HTMLElement>('.applied-chip:not([hidden]) .applied-chip__x'));
      const target = buttons[Math.min(focusIndex, buttons.length - 1)] ?? box.querySelector<HTMLElement>('.applied-chips__clear');
      target?.focus();
    }

    if (typeof ResizeObserver === 'undefined') return;
    const observer = new ResizeObserver(() => fitChips(box));
    observer.observe(box);
    return () => observer.disconnect();
  }, [signature, fallbackFocusRef]);

  if (groups.length === 0) return null;

  return (
    <div ref={boxRef} className="applied-chips" role="group" aria-label={__('Applied filters', 'minpin')}>
      {groups.map((group, index) => (
        <span key={group.id} className="applied-chip">
          <span className="applied-chip__text">
            <span className="applied-chip__key">{sprintf(__('%s:', 'minpin'), group.keyLabel)}</span>{' '}
            {group.valueLabel}
          </span>
          <button
            type="button"
            className="applied-chip__x"
            aria-label={sprintf(__('Remove %s filter', 'minpin'), group.keyLabel)}
            disabled={disabled}
            onClick={() => {
              focusIndexRef.current = index;
              // Safety net: a removal that never re-renders the chips must not leave the request behind.
              requestAnimationFrame(() => {
                focusIndexRef.current = null;
              });
              onRemove(group);
            }}
          >
            <IconX size={14} />
          </button>
        </span>
      ))}
      <button type="button" className="applied-chips__clear" disabled={disabled} onClick={onClearAll}>
        {__('Clear all', 'minpin')}
      </button>
    </div>
  );
}
