// src/Frontend/AdminApp/web/features/bookings/bookingRowFormat.ts
//
// Shared "When" formatting for the bookings list:
// used by BookingRow.tsx (desktop grid, ≥1040px container) AND BookingCard.tsx
// (phone/narrow-panel card, <1040px) so the two renderings can never drift
// apart on how a slot's date/time is spelled out.
//
// Deliberately NOT DateTimeDisplay — that component's reservation mode always
// prints "(= HH:mm local)", which the design contract forbids in this table.

import { siteClock } from '@core/time/siteClock';
import { __, sprintf } from '@wordpress/i18n';
import type { BookingEntity } from '@core/schemas/booking.schema';

// ─── Amount-column payment-state word (spec: TargetBookings.dc.html column 4) ─
//
// Plain text, not a badge — color carries the state, the word is the label.
// A leaf module (no component imports) so BookingRow.tsx (desktop grid) and
// BookingCard.tsx (narrow rows, Task 3 round 2) can both import it without a
// circular dependency between the two component files; BookingRow.tsx
// re-exports it for CustomerDetailView.tsx's existing import path.
export const PAYMENT_WORD: Record<BookingEntity['payment_status'], { label: string; className: string }> = {
  unpaid:             { label: __('unpaid', 'minpin'),             className: 'minpin-booking-payment--unpaid' },
  partial:             { label: __('partially paid', 'minpin'),    className: 'minpin-booking-payment--partial' },
  paid:                { label: __('paid', 'minpin'),              className: 'minpin-booking-payment--paid' },
  partially_refunded:  { label: __('partially refunded', 'minpin'), className: 'minpin-booking-payment--refunded' },
  refunded:            { label: __('refunded', 'minpin'),           className: 'minpin-booking-payment--refunded' },
};

/** The word for a booking's payment. A free booking has nothing to pay, so it is not "unpaid". */
export function paymentWordOf({ payment_status, totals }: Pick<BookingEntity, 'payment_status' | 'totals'>): { label: string; className: string } {
  if (payment_status === 'unpaid' && Number(totals.total) === 0) return { label: __('free of charge', 'minpin'), className: '' };
  return PAYMENT_WORD[payment_status] ?? { label: payment_status, className: '' };
}

/** The slot fields a reservation length is read from (a saved reservation or a draft). */
interface ReservationSlot {
  start_gmt?: string | null;
  end_gmt?: string | null;
  start_time?: string | null;
  end_time?: string | null;
}

/** Length in minutes: from the instants when the row has them, else from the wall times. */
export function reservationMinutes(r: ReservationSlot): number | null {
  if (r.start_gmt && r.end_gmt) {
    const diff = (Date.parse(r.end_gmt) - Date.parse(r.start_gmt)) / 60000;
    if (Number.isFinite(diff) && diff > 0) return Math.round(diff);
  }
  const s = /^(\d{2}):(\d{2})/.exec(r.start_time ?? '');
  const e = /^(\d{2}):(\d{2})/.exec(r.end_time ?? '');
  if (!s || !e) return null;
  const diff = (Number(e[1]) * 60 + Number(e[2])) - (Number(s[1]) * 60 + Number(s[2]));
  return diff > 0 ? diff : null;
}

/** "30 min", "1 h", "1 h 30 min". */
export function formatMinutes(minutes: number): string {
  if (minutes < 60) return sprintf(__('%d min', 'minpin'), minutes);
  const hours = Math.floor(minutes / 60);
  const rest = minutes % 60;
  return rest === 0
    ? sprintf(__('%d h', 'minpin'), hours)
    : sprintf(__('%1$d h %2$d min', 'minpin'), hours, rest);
}

/** Primary line: weekday, day, month in the site timezone/locale ("Sun, 31 May"), with the year when it is not this one. */
export function formatWhenPrimary(iso: string, timeZone: string, locale: string, now: Date = new Date()): string {
  const date = new Date(iso);
  if (Number.isNaN(date.getTime())) return '—';
  try {
    const parts = new Intl.DateTimeFormat(locale, {
      weekday: 'short',
      day: 'numeric',
      month: 'short',
      year: 'numeric',
      timeZone,
    }).formatToParts(date);
    const weekday = parts.find((p) => p.type === 'weekday')?.value ?? '';
    const day = parts.find((p) => p.type === 'day')?.value ?? '';
    const month = parts.find((p) => p.type === 'month')?.value ?? '';
    const year = parts.find((p) => p.type === 'year')?.value ?? '';
    const thisYear = new Intl.DateTimeFormat(locale, { year: 'numeric', timeZone }).formatToParts(now).find((p) => p.type === 'year')?.value;
    return `${weekday}, ${day} ${month}${year === thisYear ? '' : ` ${year}`}`.trim();
  } catch {
    return '—';
  }
}

/** The time in the site's time zone and its time format (Settings → General of WordPress). */
export function formatSiteTime(iso: string, timeZone: string): string {
  return siteClock(iso, timeZone) ?? '--:--';
}
