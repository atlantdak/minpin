// src/Frontend/AdminApp/web/features/bookings/filters/bookingDateRange.ts
//
// Task 1: turns the URL's relative `when` filter (and any hand-edited date-only
// slot_from/slot_to) into the UTC ISO instants BookingFilterBuilder actually
// compares reservation start_gmt against — day boundaries computed in the SITE
// time zone, never the browser's (root cause: date presets used to send
// `slot_from=2026-09-14`, which REST v3's `format: date-time` arg rejects with
// HTTP 400; the FiltersPopover date chips also wrote browser-local midnight,
// which is wrong once the browser and site zones differ).
//
// Pure — no React, no network — so it's unit-tested directly against fixed
// `now` instants (bookingDateRange.test.ts).
import { siteWallTimeToUtcIso, utcIsoToSiteWallTime } from '@core/time/siteTime';
import type { BookingFilterParams } from '../descriptor';

export type BookingWhen = 'upcoming' | 'today' | 'tomorrow' | 'next7' | 'past';

const DAY_MS = 86_400_000;
const DATE_ONLY_RE = /^\d{4}-\d{2}-\d{2}$/;

/**
 * A time zone identifier `Intl` actually accepts, falling back to `'UTC'` for
 * an invalid one (e.g. corrupt boot payload) — callers below must never throw
 * into render over a bad zone string.
 */
function safeZone(timeZone: string): string {
  try {
    // Constructing the formatter is what validates the zone; no other effect.
    new Intl.DateTimeFormat('en-US', { timeZone });
    return timeZone;
  } catch {
    return 'UTC';
  }
}

/**
 * Adds `days` (may be negative) to a `YYYY-MM-DD` string using UTC arithmetic
 * only — never `Date#setDate()`/`new Date(y,m,d)` in the browser's local zone,
 * which would shift the result on a machine not itself running UTC.
 */
function addDaysToDateString(dateString: string, days: number): string {
  const [year, month, day] = dateString.split('-').map(Number);
  const ms = Date.UTC(year, month - 1, day) + days * DAY_MS;
  const d = new Date(ms);
  const pad = (n: number) => String(n).padStart(2, '0');
  return `${d.getUTCFullYear()}-${pad(d.getUTCMonth() + 1)}-${pad(d.getUTCDate())}`;
}

/** How far a day boundary may move to reach a wall time the clocks don't skip (real gaps are ≤ 2h). */
const MAX_BOUNDARY_SHIFT_MINUTES = 180;

/**
 * The UTC ISO instant of `time` on `date` in `zone` — or, when the clocks skip that wall time (a
 * DST change at midnight: America/Santiago 2026-09-06, America/Havana 2026-03-08), of the nearest
 * wall time that exists, stepping a minute at a time in `direction` (+1 for a day's start, -1 for
 * its end). Never throws: these run on every render of the Bookings page.
 *
 * Returns null only for a date that is no calendar day at all (a hand-edited "2026-02-31"). If
 * nothing exists within the bound (a whole skipped day, Pacific/Apia 2011-12-30) the wall time is
 * read as UTC — an approximation for a day that has no instants, instead of an error screen.
 */
function existingWallInstant(date: string, time: string, zone: string, direction: 1 | -1): string | null {
  let asUtc: string;
  try {
    asUtc = siteWallTimeToUtcIso(date, time, 'UTC');
  } catch {
    return null;
  }

  const wallMs = Date.parse(asUtc);
  for (let minutes = 0; minutes <= MAX_BOUNDARY_SHIFT_MINUTES; minutes++) {
    const wall = new Date(wallMs + direction * minutes * 60_000).toISOString();
    try {
      return siteWallTimeToUtcIso(wall.slice(0, 10), wall.slice(11, 19), zone);
    } catch {
      // Skipped by the clocks — try the next minute.
    }
  }
  return asUtc;
}

/** The first existing instant of the site day `date` (00:00:00, or later when midnight is skipped). */
export function startOfSiteDay(date: string, timeZone: string): string | null {
  return existingWallInstant(date, '00:00:00', safeZone(timeZone), 1);
}

/** The last existing second of the site day `date` (23:59:59, or earlier when the clocks skip it). */
export function endOfSiteDay(date: string, timeZone: string): string | null {
  return existingWallInstant(date, '23:59:59', safeZone(timeZone), -1);
}

/** slot_from/slot_to from the start of `first` to the end of `last`; a boundary with no instant is left out. */
function siteDaysRange(first: string, last: string, zone: string): { slot_from?: string; slot_to?: string } {
  const range: { slot_from?: string; slot_to?: string } = {};
  const from = startOfSiteDay(first, zone);
  const to = endOfSiteDay(last, zone);
  if (from !== null) range.slot_from = from;
  if (to !== null) range.slot_to = to;
  return range;
}

/** `now`'s calendar date in the site's wall clock, as `YYYY-MM-DD`. */
export function siteToday(timeZone: string, now: Date): string {
  return utcIsoToSiteWallTime(now.toISOString(), safeZone(timeZone)).date;
}

/**
 * The `slot_from`/`slot_to` UTC ISO instants (no milliseconds, `…Z`) that a
 * given relative `when` value maps to, computed from the site's calendar day
 * boundaries — not the browser's.
 */
export function whenRange(when: BookingWhen, timeZone: string, now: Date): { slot_from?: string; slot_to?: string } {
  const zone = safeZone(timeZone);

  if (when === 'past') {
    // The server compares reservation start_gmt <= slot_to, so "already passed"
    // is simply "up to right now" — no lower bound.
    return { slot_to: now.toISOString().replace(/\.\d{3}Z$/, 'Z') };
  }

  const today = siteToday(zone, now);

  if (when === 'upcoming') {
    // From this morning, not from this minute: a visit that has just begun is still today's work.
    const from = startOfSiteDay(today, zone);
    return from === null ? {} : { slot_from: from };
  }

  if (when === 'today') {
    return siteDaysRange(today, today, zone);
  }

  if (when === 'tomorrow') {
    const tomorrow = addDaysToDateString(today, 1);
    return siteDaysRange(tomorrow, tomorrow, zone);
  }

  // next7: today through today + 6 days — 7 calendar days inclusive.
  return siteDaysRange(today, addDaysToDateString(today, 6), zone);
}

/**
 * A date-only `YYYY-MM-DD` string converted to the site day's first (`start`) or last (`end`)
 * existing instant in UTC ISO; any other string (already ISO) passes through unchanged. A date that
 * is no calendar day passes through too — the server rejects it and the list shows its error state.
 */
function toIsoBoundary(value: string, zone: string, boundary: 'start' | 'end'): string {
  if (!DATE_ONLY_RE.test(value)) return value;
  return (boundary === 'start' ? startOfSiteDay(value, zone) : endOfSiteDay(value, zone)) ?? value;
}

/**
 * The URL-derived filter params, translated into what the REST API request
 * actually needs: a relative `when` (if set) replaces slot_from/slot_to with
 * its computed range and is itself dropped from the result; otherwise a
 * hand-edited date-only slot_from/slot_to becomes that site day's start/end
 * of day in UTC ISO. Every other field passes through untouched.
 */
export function toBookingRequestParams(
  params: BookingFilterParams,
  timeZone: string,
  now: Date,
): BookingFilterParams {
  const zone = safeZone(timeZone);
  const { when, slot_from, slot_to, ...rest } = params;
  const result: BookingFilterParams = { ...rest };

  if (when) {
    const range = whenRange(when, zone, now);
    if (range.slot_from !== undefined) result.slot_from = range.slot_from;
    if (range.slot_to !== undefined) result.slot_to = range.slot_to;
    return result;
  }

  if (slot_from !== undefined) result.slot_from = toIsoBoundary(slot_from, zone, 'start');
  if (slot_to !== undefined) result.slot_to = toIsoBoundary(slot_to, zone, 'end');
  return result;
}
