// analyticsPeriod.ts — ready periods as whole days of the site, and the steps each may be cut into.
import { __, sprintf } from '@wordpress/i18n';
import type { AnalyticsGroup } from '@core/schemas/analytics.schema';
import { siteToday } from '@web/features/bookings/filters/bookingDateRange';
import { wallClock } from '@core/time/siteClock';

export const PERIODS = ['today', 'yesterday', '7d', 'last-week', '30d', 'month', 'last-month', 'last-quarter', 'year', 'last-year', 'custom'] as const;
export type Period = (typeof PERIODS)[number];
/** Not "this month": on the 1st that is an empty screen. */
export const DEFAULT_PERIOD: Period = '30d';
export const isPeriod = (value: string | undefined): value is Period => (PERIODS as readonly string[]).includes(value ?? '');

export interface Days { from: string; to: string }

const iso = (year: number, month: number, day: number): string => new Date(Date.UTC(year, month, day)).toISOString().slice(0, 10);
const DAY = /^\d{4}-\d{2}-\d{2}$/;

/** Both days included. Periods that are still running end today. A custom one without both days is null. */
export function periodDays(period: Period, custom: Partial<Days>, timeZone: string, now: Date, weekStart: number): Days | null {
  const today = siteToday(timeZone, now);
  const [year, month1, day] = today.split('-').map(Number) as [number, number, number];
  const month = month1 - 1;
  const quarter = Math.floor(month / 3) * 3;
  switch (period) {
    case 'today': return { from: today, to: today };
    case 'yesterday': return { from: iso(year, month, day - 1), to: iso(year, month, day - 1) };
    case '7d': return { from: iso(year, month, day - 6), to: today };
    case 'last-week': {
      const sinceStart = (new Date(`${today}T00:00:00Z`).getUTCDay() - weekStart + 7) % 7;
      return { from: iso(year, month, day - sinceStart - 7), to: iso(year, month, day - sinceStart - 1) };
    }
    case '30d': return { from: iso(year, month, day - 29), to: today };
    case 'month': return { from: iso(year, month, 1), to: today };
    case 'last-month': return { from: iso(year, month - 1, 1), to: iso(year, month, 0) };
    case 'last-quarter': return { from: iso(year, quarter - 3, 1), to: iso(year, quarter, 0) };
    case 'year': return { from: iso(year, 0, 1), to: today };
    case 'last-year': return { from: iso(year - 1, 0, 1), to: iso(year - 1, 11, 31) };
    default:
      return DAY.test(custom.from ?? '') && DAY.test(custom.to ?? '') && custom.from! <= custom.to!
        ? { from: custom.from!, to: custom.to! }
        : null;
  }
}

/** Steps that cut the period into more than one part and not into too many to read. */
export function groupsFor({ from, to }: Days): AnalyticsGroup[] {
  const days = (Date.parse(to) - Date.parse(from)) / 86_400_000 + 1;
  const groups: Array<[AnalyticsGroup, boolean]> = [
    ['hour', days <= 2],
    ['day', days > 1 && days <= 184],
    ['week', days > 7 && days <= 1100],
    ['month', days > 28],
    ['quarter', days > 92],
    ['year', days > 366],
  ];
  return groups.filter(([, fits]) => fits).map(([group]) => group);
}

/** Same steps as AnalyticsPeriod::of() takes by itself. */
export function defaultGroup(days: Days): AnalyticsGroup {
  const count = (Date.parse(days.to) - Date.parse(days.from)) / 86_400_000 + 1;
  if (count === 1) return 'hour';
  if (count <= 45) return 'day';
  if (count <= 184) return 'week';
  return count <= 1100 ? 'month' : 'year';
}

const utc = (day: string): Date => new Date(`${day.slice(0, 10)}T00:00:00Z`);

/** "Dec 1 – 25, 2026" in the site's language. */
export function formatDays({ from, to }: Days, locale: string): string {
  const format = new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });
  return from === to ? format.format(utc(from)) : format.formatRange(utc(from), utc(to));
}

/** A part of the period: short under the chart, full in the table and the tooltip. */
export function formatPart(part: Days, group: AnalyticsGroup, locale: string, long = false): string {
  const options = (o: Intl.DateTimeFormatOptions) => new Intl.DateTimeFormat(locale, { ...o, timeZone: 'UTC' }).format(utc(part.from));
  switch (group) {
    case 'hour': return wallClock(part.from.slice(11, 16));
    case 'day': return options(long ? { weekday: 'short', day: 'numeric', month: 'short' } : { day: 'numeric', month: 'short' });
    case 'week': return long
      ? new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'short', timeZone: 'UTC' }).formatRange(utc(part.from), utc(part.to))
      : options({ day: 'numeric', month: 'short' });
    case 'month': return options({ month: 'short', year: 'numeric' });
    case 'quarter': return sprintf(/* translators: 1: number of a quarter, 2: year. */ __('Q%1$d %2$s', 'minpin'), Math.floor(utc(part.from).getUTCMonth() / 3) + 1, part.from.slice(0, 4));
    default: return part.from.slice(0, 4);
  }
}
