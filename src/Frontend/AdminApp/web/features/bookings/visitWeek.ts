// visitWeek.ts — the days New booking offers as tiles, and the free times of each.
import type { AvailabilitySlot } from '@/features/bookings/availability-queries';
import { slotWallTime } from './reservationFormat';

export const WEEK_DAYS = 6;

/** `count` calendar days from `first` (Y-m-d). */
export function daysFrom(first: string, count: number = WEEK_DAYS): string[] {
  const start = Date.parse(`${first}T12:00:00Z`);
  return Array.from({ length: count }, (_, i) => new Date(start + i * 86_400_000).toISOString().slice(0, 10));
}

/** Free slots by the calendar day they fall on in `zone`. A full slot is not a free time. */
export function freeSlotsByDay(slots: readonly AvailabilitySlot[], zone: string): Map<string, AvailabilitySlot[]> {
  const byDay = new Map<string, AvailabilitySlot[]>();
  for (const slot of slots) {
    if (slot.seats_available === 0) continue;
    const day = slotWallTime(slot.start_gmt, zone).date;
    byDay.set(day, [...(byDay.get(day) ?? []), slot]);
  }
  return byDay;
}

/** The visit has begun: staff may still record it. */
export const hasStarted = (slot: AvailabilitySlot, now: number = Date.now()): boolean => Date.parse(slot.start_gmt) < now;

/** "Sat" and "Dec 26" of a calendar day; "Dec 26, 2025" when it is not of this year. */
export function dayNames(day: string, locale: string, thisYear: number = new Date().getFullYear()): { weekday: string; date: string } {
  const at = Date.parse(`${day}T12:00:00Z`);
  const format = (options: Intl.DateTimeFormatOptions) =>
    new Intl.DateTimeFormat(locale, { ...options, timeZone: 'UTC' }).format(at);
  return { weekday: format({ weekday: 'short' }), date: format({ month: 'short', day: 'numeric', ...(day.startsWith(`${thisYear}-`) ? {} : { year: 'numeric' as const }) }) };
}

/** "HH:MM" plus minutes, on a 24-hour clock; '' for no time. */
export function addMinutes(time: string, minutes: number): string {
  const m = /^(\d{2}):(\d{2})/.exec(time);
  if (!m) return '';
  const total = (Number(m[1]) * 60 + Number(m[2]) + minutes) % 1440;
  return `${String(Math.floor(total / 60)).padStart(2, '0')}:${String(total % 60).padStart(2, '0')}`;
}
