// visitText.ts — a visit of New booking in words.
import type { ReservationDraft } from '@core/schemas/booking.schema';
import { dayNames } from './visitWeek';
import { wallClock } from '@core/time/siteClock';

/** A service with a date and a start and an end. The screen offers times only once the rest is settled. */
export function isVisitReady(visit: Pick<ReservationDraft, 'service_id' | 'date' | 'start_time' | 'end_time'>): boolean {
  return visit.service_id > 0 && Boolean(visit.date && visit.start_time && visit.end_time);
}

/** "Sat, Dec 26, 14:30"; null while the time is not chosen. */
export function visitWhen(visit: Pick<ReservationDraft, 'date' | 'start_time'>, locale: string): string | null {
  if (!visit.date || !visit.start_time) return null;
  const { weekday, date } = dayNames(visit.date, locale);
  return `${weekday}, ${date}, ${wallClock(visit.start_time)}`;
}
