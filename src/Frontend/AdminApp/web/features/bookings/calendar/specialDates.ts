// specialDates.ts — closures, days off and special hours: what the calendar says about them.
import { __, sprintf } from '@wordpress/i18n';
import type { CalendarDates } from './useCalendar';

export function datesOn(dates: CalendarDates[], day: string): CalendarDates[] {
  return dates.filter((d) => d.start_date <= day && d.end_date >= day);
}

export const isClosure = (d: CalendarDates) => d.employee_id === 0;

/** Nobody works anywhere on this day. */
export const closedForAll = (dates: CalendarDates[]) => dates.some((d) => isClosure(d) && d.name === '');

/** One line for each kind; a closure for everyone leaves nothing else to say. */
export function datesText(dates: CalendarDates[]): string[] {
  if (closedForAll(dates)) return [__('Closed for everyone', 'minpin')];
  const names = (of: CalendarDates[]) => [...new Set(of.map((d) => d.name))].join(', ');
  const closed = dates.filter(isClosure);
  const off = dates.filter((d) => !isClosure(d) && d.type === 'day_off');
  const hours = dates.filter((d) => d.type === 'hours');
  return [
    closed.length > 0 && sprintf(/* translators: %s: name of a location. */ __('Closed: %s', 'minpin'), names(closed)),
    off.length > 0 && sprintf(/* translators: %s: names of employees. */ __('Day off: %s', 'minpin'), names(off)),
    hours.length > 0 && sprintf(/* translators: %s: names of employees. */ __('Special hours: %s', 'minpin'), names(hours)),
  ].filter((line): line is string => line !== false);
}
