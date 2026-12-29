// calendarDates.ts — calendar days as "Y-m-d" strings. Pure, no time zone: which day it is now on the
// site is siteToday()'s business.
import { formatPhpDate } from '@core/format/phpDate';
import { siteWallTimeToUtcIso } from '@core/time/siteTime';
import { startOfSiteDay } from '../filters/bookingDateRange';

export type CalendarSpan = 'day' | 'week' | 'month';

/** Minutes of a day: [start, end). */
export interface Span { start: number; end: number }

export const DAY = 1440;
const DAY_MS = 86_400_000;

const at = (day: string): Date => new Date(`${day}T12:00:00Z`);
const iso = (date: Date): string => date.toISOString().slice(0, 10);

/** A real calendar day: "2026-02-31" is not. */
export function isDay(value: string | undefined): value is string {
  return value !== undefined && /^\d{4}-\d{2}-\d{2}$/.test(value)
    && !Number.isNaN(at(value).getTime()) && iso(at(value)) === value;
}

export function addDays(day: string, days: number): string {
  return iso(new Date(at(day).getTime() + days * DAY_MS));
}

/** 0 = Sunday. */
export function weekday(day: string): number {
  return at(day).getUTCDay();
}

export function weekStart(day: string, firstWeekday: number): string {
  return addDays(day, -((weekday(day) - firstWeekday + 7) % 7));
}

/** Every day the view shows; a month comes with the days that fill its first and last week. */
export function daysOf(span: CalendarSpan, day: string, firstWeekday: number): string[] {
  if (span === 'day') return [day];
  const first = weekStart(span === 'week' ? day : `${day.slice(0, 7)}-01`, firstWeekday);
  let count = 7;
  if (span === 'month') {
    while (addDays(first, count).slice(0, 7) === day.slice(0, 7)) count += 7;
  }
  return Array.from({ length: count }, (_, i) => addDays(first, i));
}

/** The same place one day, week or month away; Jan 31 goes to the last day of February. */
export function step(span: CalendarSpan, day: string, direction: 1 | -1): string {
  if (span !== 'month') return addDays(day, direction * (span === 'week' ? 7 : 1));
  const [year, month, date] = day.split('-').map(Number);
  const last = new Date(Date.UTC(year, month - 1 + direction + 1, 0, 12));
  return `${iso(last).slice(0, 8)}${String(Math.min(date, last.getUTCDate())).padStart(2, '0')}`;
}

export function formatDay(day: string, locale: string, options: Intl.DateTimeFormatOptions): string {
  return new Intl.DateTimeFormat(locale, { ...options, timeZone: 'UTC' }).format(at(day));
}

/** What the toolbar says: a day, a range of days or a month. */
export function spanTitle(span: CalendarSpan, day: string, firstWeekday: number, locale: string): string {
  if (span === 'day') return formatDay(day, locale, { weekday: 'short', day: 'numeric', month: 'long', year: 'numeric' });
  if (span === 'month') return formatDay(day, locale, { month: 'long', year: 'numeric' });
  const days = daysOf('week', day, firstWeekday);
  return new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' })
    .formatRange(at(days[0]), at(days[6]));
}

/** "HH:MM" of a minute of the day. */
export function wallTime(minute: number): string {
  return `${String(Math.floor(minute / 60)).padStart(2, '0')}:${String(minute % 60).padStart(2, '0')}`;
}

/** Minute of the day of "HH:MM…". */
export function minuteOf(time: string): number {
  return Number(time.slice(0, 2)) * 60 + Number(time.slice(3, 5));
}

/** A minute of the day in the site's time format. */
export function clockText(minute: number, timeFormat: string): string {
  return formatPhpDate(timeFormat, {
    year: 2000, month: 1, day: 1, weekday: 6, hour: Math.floor(minute / 60) % 24, minute: minute % 60,
  });
}

/** The part of the day the clocks skip when summer time begins; null on every other day. */
export function skippedTime(day: string, timeZone: string): Span | null {
  const from = startOfSiteDay(day, timeZone);
  const to = startOfSiteDay(addDays(day, 1), timeZone);
  if (from === null || to === null || Date.parse(to) - Date.parse(from) >= DAY_MS) return null;
  let start = -1;
  for (let minute = 0; minute < DAY; minute += 15) {
    let exists = true;
    try {
      siteWallTimeToUtcIso(day, wallTime(minute), timeZone);
    } catch {
      exists = false;
    }
    if (!exists && start === -1) start = minute;
    if (exists && start !== -1) return { start, end: minute };
  }
  return null;
}
