// dayBoard.ts — the arithmetic of the Overview day board. Pure: minutes of the site day in, positions out.
import type { BoardEmployee, BoardVisit, OverviewBoard } from '@core/schemas/overview.schema';
import { wallClock } from '@core/time/siteClock';

export interface Span { start: number; end: number }

const HOUR = 60;
const DAY = 1440;
/** The hours shown when nobody works and nothing is booked. */
const DEFAULT_RANGE: Span = { start: 9 * HOUR, end: 18 * HOUR };

/** Whole hours that hold every working hour and every visit of the day. */
export function dayRange(employees: BoardEmployee[], visits: BoardVisit[]): Span {
  const spans: Span[] = [...employees.flatMap((e) => e.hours ?? []), ...visits];
  if (spans.length === 0) return DEFAULT_RANGE;
  const start = Math.floor(Math.min(...spans.map((s) => s.start)) / HOUR) * HOUR;
  const end = Math.ceil(Math.max(...spans.map((s) => s.end)) / HOUR) * HOUR;
  // A single short visit still gets a readable axis.
  return end - start >= 4 * HOUR ? { start, end } : { start: Math.max(0, Math.min(start, DAY - 4 * HOUR)), end: Math.min(DAY, Math.max(end, start + 4 * HOUR)) };
}

/** The parts of the range outside the given hours. */
export function offHours(hours: Span[], range: Span): Span[] {
  const out: Span[] = [];
  let at = range.start;
  for (const h of [...hours].sort((a, b) => a.start - b.start)) {
    if (h.start > at) out.push({ start: at, end: Math.min(h.start, range.end) });
    at = Math.max(at, h.end);
  }
  if (at < range.end) out.push({ start: at, end: range.end });
  return out;
}

/** Visits at the same time go to separate lanes instead of covering each other. */
export function toLanes(visits: BoardVisit[]): { visit: BoardVisit; lane: number }[] {
  const ends: number[] = [];
  return [...visits].sort((a, b) => a.start - b.start || a.id - b.id).map((visit) => {
    let lane = ends.findIndex((end) => end <= visit.start);
    if (lane === -1) lane = ends.length;
    ends[lane] = Math.max(visit.end, visit.start + 1);
    return { visit, lane };
  });
}

/** Position of a span inside the range, in percent. */
export function place(span: Span, range: Span): { left: number; width: number } {
  const size = range.end - range.start;
  const from = Math.max(span.start, range.start);
  const to = Math.min(span.end, range.end);
  return { left: ((from - range.start) / size) * 100, width: (Math.max(0, to - from) / size) * 100 };
}

/** Labels for the axis: every hour, or every second / third one when the day is long. */
export function axisHours(range: Span, most = 10): number[] {
  const count = (range.end - range.start) / HOUR;
  const step = Math.max(1, Math.ceil(count / most)) * HOUR;
  const out: number[] = [];
  for (let at = range.start; at < range.end; at += step) out.push(at);
  return out;
}

export function clock(minute: number): string {
  const h = Math.floor(minute / HOUR) % 24;
  return wallClock(`${String(h).padStart(2, '0')}:${String(minute % HOUR).padStart(2, '0')}`);
}

export interface BoardRow { employee: BoardEmployee; visits: BoardVisit[]; places: string[] }

/** One row per employee; with a location chosen, only who works or has a visit there. */
export function boardRows(board: OverviewBoard, locationId: number | null): BoardRow[] {
  const names = new Map(board.locations.map((l) => [l.id, l.name]));
  return board.employees.flatMap((employee) => {
    const visits = board.visits.filter((v) => v.employee_id === employee.id && (locationId === null || v.location_id === locationId));
    const hours = employee.hours?.filter((h) => locationId === null || h.location_id === locationId) ?? null;
    if (locationId !== null && visits.length === 0 && (hours === null || hours.length === 0)) return [];
    const ids = new Set([...(hours ?? []), ...visits].map((s) => s.location_id));
    const places = [...ids].flatMap((id) => (id !== null && names.has(id) ? [names.get(id) as string] : []));
    return [{ employee: { ...employee, hours }, visits, places }];
  });
}
