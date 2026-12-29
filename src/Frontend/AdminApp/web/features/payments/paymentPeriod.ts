// paymentPeriod.ts — the period of the Payments screen as whole days of the site.
import { siteToday } from '@web/features/bookings/filters/bookingDateRange';

export const PERIODS = ['month', 'last-month', '30d', 'year', 'all', 'custom'] as const;
export type Period = (typeof PERIODS)[number];
export const DEFAULT_PERIOD: Period = 'month';

export const isPeriod = (value: string | undefined): value is Period => (PERIODS as readonly string[]).includes(value ?? '');

export interface DayRange { from?: string; to?: string }

const iso = (year: number, month: number, day: number): string => new Date(Date.UTC(year, month, day)).toISOString().slice(0, 10);

/** Both days included. `custom` is what the viewer typed, and `all` has no ends. */
export function periodRange(period: Period, custom: DayRange, timeZone: string, now: Date): DayRange {
  const today = siteToday(timeZone, now);
  const [year, month, day] = today.split('-').map(Number) as [number, number, number];
  switch (period) {
    case 'month': return { from: iso(year, month - 1, 1), to: iso(year, month, 0) };
    case 'last-month': return { from: iso(year, month - 2, 1), to: iso(year, month - 1, 0) };
    case '30d': return { from: iso(year, month - 1, day - 29), to: today };
    case 'year': return { from: iso(year, 0, 1), to: iso(year, 11, 31) };
    case 'custom': return custom;
    default: return {};
  }
}
