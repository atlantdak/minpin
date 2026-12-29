// calendarLayout.ts — where visits stand on a day. Pure: visits in site wall time in, minutes and lanes out.
import type { BookingStatus } from '@core/schemas/booking.schema';
import type { CalendarVisit, CalendarPersonDay } from './useCalendar';
import { DAY, minuteOf, type Span } from './calendarDates';

/** Shorter visits are drawn as if they took this long, so there is something to read and press. */
export const MIN_DRAWN = 15;

/** One thing on the calendar: a visit, or several bookings of one group visit. */
export interface Block extends Span {
  key: string;
  visits: CalendarVisit[];
  /** It began the day before / goes on the next day. */
  before: boolean;
  after: boolean;
}

/** The visits of `day` in time order. A visit across midnight stands on both days, cut at midnight. */
export function blocksOf(visits: readonly CalendarVisit[], day: string): Block[] {
  const blocks = new Map<string, Block>();
  for (const visit of visits) {
    const first = visit.start.slice(0, 10);
    const last = visit.end.slice(0, 10);
    if (day < first || day > last) continue;
    const start = day === first ? minuteOf(visit.start.slice(11)) : 0;
    let end = day === last ? minuteOf(visit.end.slice(11)) : DAY;
    // The clocks went back during the visit: by the wall it ends before it starts.
    if (first === last && end <= start) end = Math.min(DAY, start + visit.minutes);
    if (end <= start) continue;

    // Several bookings of the same service, person and time are one group visit.
    const key = [visit.employee_id, visit.service_id, visit.location_id, visit.start_gmt, visit.minutes].join('|');
    const block = blocks.get(key);
    if (block) block.visits.push(visit);
    else blocks.set(key, { key, visits: [visit], start, end, before: day > first, after: day < last });
  }
  return [...blocks.values()].sort((a, b) => a.start - b.start || b.end - a.end || a.visits[0].id - b.visits[0].id);
}

export interface Placed { block: Block; lane: number; lanes: number }

/** Blocks at the same time stand side by side and share the width; the rest keep the whole of it. */
export function toLanes(blocks: readonly Block[]): Placed[] {
  const placed: Placed[] = [];
  let cluster: Placed[] = [];
  let ends: number[] = [];
  const close = () => {
    for (const item of cluster) item.lanes = ends.length;
    placed.push(...cluster);
    cluster = [];
    ends = [];
  };
  for (const block of blocks) {
    if (ends.length > 0 && Math.max(...ends) <= block.start) close();
    let lane = ends.findIndex((end) => end <= block.start);
    if (lane === -1) lane = ends.length;
    ends[lane] = Math.max(block.end, block.start + MIN_DRAWN);
    cluster.push({ block, lane, lanes: 0 });
  }
  close();
  return placed;
}

/** Whole hours to draw: working hours and visits with an hour around them, at least eight. */
export function hoursToShow(days: readonly CalendarPersonDay[], blocks: readonly Block[]): Span {
  const spans: Span[] = [...days.flatMap((d) => d.work), ...blocks];
  const start = spans.length === 0 ? 9 * 60 : Math.min(...spans.map((s) => s.start));
  const end = spans.length === 0 ? 18 * 60 : Math.max(...spans.map((s) => s.end));
  const from = Math.max(0, Math.floor(start / 60) * 60 - 60);
  const to = Math.min(DAY, Math.max(Math.ceil(end / 60) * 60 + 60, from + 8 * 60));
  return { start: Math.min(from, to - 8 * 60), end: to };
}

/** The parts of `shown` outside the working hours. */
export function offHours(work: readonly Span[], shown: Span): Span[] {
  const off: Span[] = [];
  let at = shown.start;
  for (const span of [...work].sort((a, b) => a.start - b.start)) {
    if (span.start > at) off.push({ start: at, end: Math.min(span.start, shown.end) });
    at = Math.max(at, span.end);
  }
  if (at < shown.end) off.push({ start: at, end: shown.end });
  return off;
}

/** Bookings in the blocks: a group counts as many as it has. */
export function visitsIn(blocks: readonly Block[]): number {
  return blocks.reduce((sum, block) => sum + block.visits.length, 0);
}

/** People in a block: the seats of all its bookings. */
export function peopleIn(block: Block): number {
  return block.visits.reduce((sum, visit) => sum + visit.people, 0);
}

/** The status a block is drawn in: the shared one, else the one that still waits for an answer. */
export function blockStatus(block: Block): BookingStatus {
  const statuses = block.visits.map((v) => v.status);
  return statuses.find((s) => s === 'pending' || s === 'on-hold') ?? statuses.find((s) => s === 'confirmed') ?? statuses[0];
}

/** Statuses of a visit that is still ahead: only such a visit can be moved. */
const MOVABLE: readonly BookingStatus[] = ['pending', 'on-hold', 'confirmed'];

/** A whole single visit can be dragged; a group or a visit cut at midnight is changed on its page. */
export function isMovable(block: Block): boolean {
  return block.visits.length === 1 && !block.before && !block.after && MOVABLE.includes(block.visits[0].status);
}
