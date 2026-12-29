// StatusTimeline.tsx — the "History" card body on the booking detail (Stage 2, Task 10).
//
// One entry per activity-log row, newest first: a coloured dot, a readable action ("Confirmed",
// "Booking created"), and "18 May 2026, 11:00 · admin" in the site time zone — never a raw offset.
// Class names: minpin-status-timeline (list), minpin-timeline-entry(--{colour}) (entries).

import React from 'react';
import { __ } from '@wordpress/i18n';
import { BOOKING_STATUS_META, type BookingStatus } from '@core/schemas/booking.schema';
import { bookingStatusLabel } from '@web/components/ui/bookingStatusTone';
import { formatSiteTime } from './bookingRowFormat';

const ACTION_COLOR: Record<string, string> = {
  confirmed:    'green',
  completed:    'blue',
  cancelled:    'red',
  rejected:     'red',
  pending:      'yellow',
  refunded:     'purple',
  'no-show':    'orange',
  draft:        'gray',
  'in-progress': 'blue',
  'on-hold':    'cyan',
  failed:       'rose',
};

interface Entry {
  id: number;
  action: string;
  user_name?: string | null;
  created_at: string;
  description?: string;
}

interface Props {
  entries: Entry[];
  siteTimezone: string;
  /** BCP 47 locale for the date (boot env.localeBcp47). */
  locale?: string;
}

/** A readable name for an activity-log action. Statuses use the badge labels. */
export function timelineActionLabel(action: string): string {
  if (Object.prototype.hasOwnProperty.call(BOOKING_STATUS_META, action)) {
    return bookingStatusLabel(action as BookingStatus);
  }
  const names: Record<string, string> = {
    created: __('Booking created', 'minpin'),
    updated: __('Booking updated', 'minpin'),
    log_entry: __('Note', 'minpin'),
    staff_note: __('Entry by staff', 'minpin'),
    payment_promised: __('Will pay without the site', 'minpin'),
    payment_recorded: __('Payment recorded', 'minpin'),
    payment_refunded: __('Refunded', 'minpin'),
    payment_corrected: __('Payment corrected', 'minpin'),
    payment_record_cancelled: __('Payment record cancelled', 'minpin'),
    payment_confirmed_booking: __('Paid and confirmed', 'minpin'),
    payment_hold_confirmed_booking: __('Confirmed, money on hold', 'minpin'),
    payment_hold_ending: __('Money on hold ends soon', 'minpin'),
    payment_hold_captured: __('Held money taken', 'minpin'),
    payment_hold_released: __('Held money released', 'minpin'),
    payment_mismatch: __('Payment needs a check', 'minpin'),
    coupon_limit_exceeded: __('Coupon used over its limit', 'minpin'),
    public_booking_payment_degraded: __('Waiting for confirmation', 'minpin'),
    schedule_break_override: __('Booked during a break', 'minpin'),
  };
  if (Object.prototype.hasOwnProperty.call(names, action)) return names[action];
  const words = action.replace(/[._-]+/g, ' ').trim();
  return words === '' ? action : words.charAt(0).toUpperCase() + words.slice(1);
}

/** The log stores "YYYY-MM-DD HH:MM:SS" in UTC; an ISO string is taken as is. */
function toInstant(value: string): Date {
  const mysql = /^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/.test(value);
  return new Date(mysql ? `${value.replace(' ', 'T')}Z` : value);
}

/** "18 May 2026, 11:00" in the site time zone and locale. */
export function formatTimelineWhen(value: string, timeZone: string, locale: string): string {
  const instant = toInstant(value);
  if (Number.isNaN(instant.getTime())) return '—';
  try {
    const date = new Intl.DateTimeFormat(locale, {
      day: 'numeric',
      month: 'short',
      year: 'numeric',
      timeZone,
    }).format(instant);
    return `${date}, ${formatSiteTime(instant.toISOString(), timeZone)}`;
  } catch {
    return '—';
  }
}

export function StatusTimeline({ entries, siteTimezone, locale = 'en-US' }: Props) {
  const sorted = [...entries].sort((a, b) => b.created_at.localeCompare(a.created_at));
  if (sorted.length === 0) {
    return (
      <p className="minpin-timeline-empty" data-testid="status-timeline-empty">
        {__('Nothing yet.', 'minpin')}
      </p>
    );
  }
  return (
    <ol className="minpin-status-timeline">
      {sorted.map((e) => {
        const color = ACTION_COLOR[e.action];
        const cls = color
          ? `minpin-timeline-entry minpin-timeline-entry--${color}`
          : 'minpin-timeline-entry';
        return (
          <li key={e.id} role="listitem" className={cls}>
            <span className="minpin-timeline-action">{timelineActionLabel(e.action)}</span>
            <span className="minpin-timeline-meta">
              <time dateTime={e.created_at}>{formatTimelineWhen(e.created_at, siteTimezone, locale)}</time>
              {' · '}
              <span className="minpin-timeline-actor">{e.user_name || __('system', 'minpin')}</span>
            </span>
            {e.description && (
              <span className="minpin-timeline-description">{e.description}</span>
            )}
          </li>
        );
      })}
    </ol>
  );
}
