// bookingDays.ts — the bookings of one page split by the day of the visit, in the site time zone.
import { __ } from '@wordpress/i18n';
import type { BookingEntity } from '@core/schemas/booking.schema';
import { siteToday } from './filters/bookingDateRange';
import { shownVisit, type VisitRange } from './deriveBookingRowInfo';

export interface BookingDay {
  /** Of its own on the page: a day can come twice when a booking of several visits stands between. */
  key: string;
  /** "Today, December 25", "Monday, December 28"; the year when it is not this one. */
  title: string;
  bookings: BookingEntity[];
}

/** The rows keep the order they came in: only neighbours of one day are put together. */
export function groupByVisitDay(
  bookings: BookingEntity[],
  options: { timeZone: string; locale: string; now: Date; range?: VisitRange },
): BookingDay[] {
  const { timeZone, locale, now, range } = options;
  const today = siteToday(timeZone, now);
  const tomorrow = siteToday('UTC', new Date(Date.parse(`${today}T12:00:00Z`) + 86_400_000));
  const days: BookingDay[] = [];
  let lastDay: string | null = null;
  for (const booking of bookings) {
    const visit = shownVisit(booking.reservations ?? [], range);
    const day = visit ? siteToday(timeZone, new Date(visit.start_gmt)) : '';
    let last = days[days.length - 1];
    if (!last || lastDay !== day) {
      lastDay = day;
      last = { key: `${day}#${booking.id}`, title: day === '' ? __('No visit time', 'minpin') : dayTitle(day, today, tomorrow, locale), bookings: [] };
      days.push(last);
    }
    last.bookings.push(booking);
  }
  return days;
}

function dayTitle(day: string, today: string, tomorrow: string, locale: string): string {
  const near = day === today ? __('Today', 'minpin') : day === tomorrow ? __('Tomorrow', 'minpin') : null;
  const date = new Date(`${day}T12:00:00Z`).toLocaleDateString(locale, {
    timeZone: 'UTC',
    month: 'long',
    day: 'numeric',
    ...(near === null ? { weekday: 'long' as const } : {}),
    ...(day.slice(0, 4) !== today.slice(0, 4) ? { year: 'numeric' as const } : {}),
  });
  return near === null ? date : `${near}, ${date}`;
}
