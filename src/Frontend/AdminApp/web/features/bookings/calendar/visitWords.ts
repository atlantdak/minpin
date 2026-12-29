// visitWords.ts — what the calendar says about a visit, on screen and to a screen reader.
import { __, _n, sprintf } from '@wordpress/i18n';
import { BOOKING_STATUS_META, type BookingStatus } from '@core/schemas/booking.schema';
import { bookingStatusLabel, bookingStatusTone } from '@web/components/ui/bookingStatusTone';
import { clockText } from './calendarDates';
import { blockStatus, peopleIn, type Block } from './calendarLayout';
import type { CalendarData } from './useCalendar';

export interface Names {
  employee: (id: number) => string;
  service: (id: number) => string;
  location: (id: number | null) => string;
}

/** A deleted service or employee still has visits: the number stands in for the name. */
export function namesOf(data: CalendarData): Names {
  const lookup = (items: { id: number; name: string }[]) => {
    const byId = new Map(items.map((item) => [item.id, item.name]));
    return (id: number) => byId.get(id) ?? `#${id}`;
  };
  const location = lookup(data.locations);
  return {
    employee: lookup(data.employees),
    service: lookup(data.services),
    location: (id) => (id === null ? '' : location(id)),
  };
}

/** "10:00–11:00"; a visit cut at midnight says which way it goes on. */
export function blockTime(block: Block, timeFormat: string): string {
  const { visits: [visit], before, after } = block;
  const text = (wall: string) => clockText(Number(wall.slice(11, 13)) * 60 + Number(wall.slice(14, 16)), timeFormat);
  const range = `${text(visit.start)}–${text(visit.end)}`;
  if (before) return sprintf(/* translators: %s: a time range, e.g. 23:00–01:00. */ __('%s, from the day before', 'minpin'), range);
  if (after) return sprintf(/* translators: %s: a time range, e.g. 23:00–01:00. */ __('%s, into the next day', 'minpin'), range);
  return range;
}

/** The customer, or how many are coming to a group visit. */
export function blockWho(block: Block): string {
  if (block.visits.length === 1) return block.visits[0].customer;
  const people = peopleIn(block);
  return sprintf(_n('Group, %d person', 'Group, %d people', people, 'minpin'), people);
}

export function blockLabel(block: Block, names: Names, timeFormat: string): string {
  const [visit] = block.visits;
  return [
    blockTime(block, timeFormat),
    blockWho(block),
    names.service(visit.service_id),
    names.employee(visit.employee_id),
    bookingStatusLabel(blockStatus(block)),
  ].join(', ');
}

/** Colour and edge of a status: the edge tells it apart without the colour. */
export function statusLook(block: Block): { 'data-tone': string; 'data-edge': string } {
  return lookOf(blockStatus(block));
}

export function lookOf(status: BookingStatus): { 'data-tone': string; 'data-edge': string } {
  return { 'data-tone': bookingStatusTone(status), 'data-edge': status === 'cancelled' ? 'struck' : BOOKING_STATUS_META[status].borderStyle };
}

export function visitCount(count: number): string {
  return sprintf(_n('%d visit', '%d visits', count, 'minpin'), count);
}
