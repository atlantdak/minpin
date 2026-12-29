// src/Frontend/AdminApp/web/features/bookings/reservationFormat.ts
//
// How a reservation's date, slot times and time zones are spelled out. Shared by the new-booking
// screen (ReservationBuilder) and the booking page (BookingReservations / ReservationEditor), so the two
// can never drift apart on what a date or a slot time looks like.

import { utcIsoToSiteWallTime } from '@core/time/siteTime';

/** Popular IANA timezone strings for the time-zone picker. */
export const COMMON_TIMEZONES = [
  'UTC',
  'America/New_York',
  'America/Chicago',
  'America/Denver',
  'America/Los_Angeles',
  'America/Phoenix',
  'America/Anchorage',
  'America/Honolulu',
  'Europe/London',
  'Europe/Paris',
  'Europe/Berlin',
  'Europe/Moscow',
  'Asia/Dubai',
  'Asia/Kolkata',
  'Asia/Bangkok',
  'Asia/Shanghai',
  'Asia/Tokyo',
  'Asia/Seoul',
  'Australia/Sydney',
  'Pacific/Auckland',
].map((tz) => ({ id: tz, label: tz }));

/**
 * A slot instant as the wall clock of the row's time zone. `timeZone` is already one Intl accepts
 * (reservationTimeZone), but a RangeError must never escape the picker's handler, so an instant that
 * cannot be converted falls back to its raw UTC date and "HH:MM".
 */
export function slotWallTime(iso: string, timeZone: string): { date: string; time: string } {
  try {
    return utcIsoToSiteWallTime(iso, timeZone);
  } catch {
    return { date: iso.slice(0, 10), time: iso.slice(11, 16) };
  }
}

/**
 * "Sunday, 31 May 2026" for the row's own calendar date. The date is already a wall date in the row's
 * time zone, so it is formatted at noon UTC in UTC — no zone can move it to a neighbouring day.
 */
export function formatReservationDate(date: string, locale: string): string {
  const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(date);
  if (!m) return date;
  try {
    return new Intl.DateTimeFormat(locale, {
      weekday: 'long',
      day: 'numeric',
      month: 'long',
      year: 'numeric',
      timeZone: 'UTC',
    }).format(new Date(Date.UTC(Number(m[1]), Number(m[2]) - 1, Number(m[3]), 12)));
  } catch {
    return date;
  }
}
