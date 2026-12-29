// AvailabilityPicker.tsx — keyboard-navigable slot grid for admin booking forms.
//
// Implements WCAG 2.1 AA grid pattern:
//   - role="grid" wrapper, role="row", role="gridcell" per slot button
//   - Arrow key navigation (Left/Right/Up/Down) moves focus across slots
//   - Unavailable slots: aria-disabled="true" + tabIndex=-1, click ignored
//   - Selected slot: aria-pressed="true"
//
// Today's hours that have passed are offered to staff too, after the coming ones and under their own words.
//
// The component is intentionally display-only: the parent owns selection state
// and slot data (fetched via useAvailability).

import React, { useRef } from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import type { AvailabilitySlot } from '@/features/bookings/availability-queries';
import { hasStarted } from './visitWeek';
import { utcIsoToSiteWallTime } from '@core/time/siteTime';

interface Props {
  slots: AvailabilitySlot[];
  /** Zone the slot times are shown in — the row's time zone (spec F52). Without it: UTC "HH:MM" of start_gmt. */
  timeZone?: string;
  /** start_gmt of the currently selected slot, or undefined for none. */
  selectedSlot?: string;
  onSelect: (slot: AvailabilitySlot) => void;
}

/** Extract "HH:MM" from an ISO-8601 UTC timestamp (e.g. "2026-05-01T08:00:00Z" → "08:00"). */
function extractHHMM(isoUtc: string): string {
  // "T08:00" is at index 11; take 5 chars for "HH:MM"
  return isoUtc.slice(11, 16);
}

/**
 * Slot label: "HH:MM" of start_gmt in `timeZone` (the row's time zone). Without a zone, or when the
 * conversion throws (a zone Intl rejects), the UTC "HH:MM" of the instant — a RangeError must not
 * escape render, where it would replace the whole admin with the error boundary's state.
 */
function slotLabel(isoUtc: string, timeZone: string | undefined): string {
  if (!timeZone) return extractHHMM(isoUtc);
  try {
    return utcIsoToSiteWallTime(isoUtc, timeZone).time;
  } catch {
    return extractHHMM(isoUtc);
  }
}

export function AvailabilityPicker({ slots, selectedSlot, onSelect, timeZone }: Props) {
  // One ref per slot button; used for programmatic focus on arrow-key navigation.
  const refs = useRef<(HTMLButtonElement | null)[]>([]);

  const handleKeyDown = (e: React.KeyboardEvent, idx: number) => {
    if (e.key === 'ArrowRight' || e.key === 'ArrowDown') {
      e.preventDefault();
      refs.current[idx + 1]?.focus();
    } else if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') {
      e.preventDefault();
      refs.current[idx - 1]?.focus();
    }
    // Enter/Space are handled natively by the button element
  };

  const past = slots.filter((slot) => hasStarted(slot));
  const ordered = [...slots.filter((slot) => !hasStarted(slot)), ...past];
  const firstPast = ordered.length - past.length;

  const grid = (label: string, from: number, to: number) => (
    <div role="grid" className="minpin-availability-picker" aria-label={label}>
      <div role="row">
        {ordered.slice(from, to).map((slot, i) => {
          const idx = from + i;
          const isUnavailable = slot.seats_available === 0;
          const isSelected    = slot.start_gmt === selectedSlot;
          const time          = slotLabel(slot.start_gmt, timeZone);

          return (
            <div key={slot.start_gmt} role="gridcell">
              <button
                ref={el => { refs.current[idx] = el; }}
                type="button"
                aria-disabled={isUnavailable ? 'true' : undefined}
                aria-pressed={isSelected ? 'true' : 'false'}
                aria-label={sprintf(
                  /* translators: 1: time, 2: number of free seats. */
                  _n('Available at %1$s, %2$d seat', 'Available at %1$s, %2$d seats', slot.seats_available, 'minpin'),
                  time, slot.seats_available,
                )}
                tabIndex={isUnavailable ? -1 : 0}
                className={[
                  'minpin-slot-btn',
                  isSelected    ? 'minpin-slot-btn--selected'   : '',
                  isUnavailable ? 'minpin-slot-btn--unavailable' : '',
                ].join(' ').trim()}
                onClick={() => { if (!isUnavailable) { onSelect(slot); } }}
                onKeyDown={(e) => handleKeyDown(e, idx)}
              >
                {time}
              </button>
            </div>
          );
        })}
      </div>
    </div>
  );

  return (
    <>
      {firstPast > 0 && grid(__('Available time slots', 'minpin'), 0, firstPast)}
      {past.length > 0 && (
        <div className="minpin-past-slots">
          <p>{__('Already passed: to record a visit that has begun', 'minpin')}</p>
          {grid(__('Time that has already passed', 'minpin'), firstPast, ordered.length)}
        </div>
      )}
    </>
  );
}
