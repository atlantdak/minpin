// What a week of schedule blocks adds up to, and the edits that touch a whole day.
import { __, sprintf } from '@wordpress/i18n';
import { durationLabel } from '@core/catalog/facts';
import { BLOCK_TYPE_LABELS, DAYS_ORDER, newBlock, type ScheduleBlock, type WeekData } from './schedule-schema';
import { wallRange } from '@core/time/siteClock';

export const DAY_FULL: Record<number, string> = {
  0: __('Sunday', 'minpin'), 1: __('Monday', 'minpin'), 2: __('Tuesday', 'minpin'), 3: __('Wednesday', 'minpin'), 4: __('Thursday', 'minpin'), 5: __('Friday', 'minpin'), 6: __('Saturday', 'minpin'),
};
const WEEKDAYS = [1, 2, 3, 4, 5];

export const toMinutes = (time: string): number => {
  const [h, m] = time.split(':').map(Number);
  return h * 60 + m;
};

export interface DayFacts {
  /** The viewer's own shifts: a branch manager sees a colleague's other work as `elsewhere`. */
  working: boolean;
  /** Work minus the breaks inside it. */
  minutes: number;
  work: string[];
  pauses: string[];
  elsewhere: string[];
}

const byStart = (a: ScheduleBlock, b: ScheduleBlock) => a.start_time.localeCompare(b.start_time);
const range = (b: ScheduleBlock) => wallRange(b.start_time, b.end_time);

export function dayFacts(blocks: ScheduleBlock[]): DayFacts {
  const work = blocks.filter((b) => b.type === 'work' && !b.restricted).sort(byStart);
  const elsewhere = blocks.filter((b) => b.type === 'work' && b.restricted).sort(byStart)
    .map((b) => sprintf(/* translators: %s: hours like 09:00–12:00. */ __('Busy elsewhere %s', 'minpin'), range(b)));
  if (work.length === 0 || blocks.some((b) => b.type === 'day_off')) {
    return { working: false, minutes: 0, work: [], pauses: [], elsewhere };
  }
  const pauses = blocks.filter((b) => b.type === 'break' || b.type === 'lunch').sort(byStart);
  let minutes = 0;
  for (const w of work) {
    const [from, to] = [toMinutes(w.start_time), toMinutes(w.end_time)];
    minutes += Math.max(0, to - from);
    for (const p of pauses) {
      minutes -= Math.max(0, Math.min(to, toMinutes(p.end_time)) - Math.max(from, toMinutes(p.start_time)));
    }
  }
  return {
    working: true,
    minutes: Math.max(0, minutes),
    work: work.map(range),
    pauses: pauses.map((p) => `${BLOCK_TYPE_LABELS[p.type]} ${range(p)}`),
    elsewhere,
  };
}

export const hoursLabel = (minutes: number): string => (minutes === 0 ? sprintf(__('%d h', 'minpin'), 0) : durationLabel(minutes));

/** Three or more days in a row become a span, in the Monday-first order. */
export function daysLabel(days: number[]): string {
  const at = days.map((d) => DAYS_ORDER.indexOf(d as (typeof DAYS_ORDER)[number])).sort((a, b) => a - b);
  const name = (i: number) => DAY_FULL[DAYS_ORDER[i]];
  const last = at[at.length - 1];
  if (at.length > 2 && last - at[0] === at.length - 1) {
    /* translators: days of the week: 1: first, 2: last. */
    return sprintf(__('%1$s to %2$s', 'minpin'), name(at[0]), name(last));
  }
  return at.map(name).join(', ');
}

/** `branch`: a colleague's week, of which the viewer's locations are only a part. */
export function weekSummary(week: WeekData, branch = false): string {
  const days = DAYS_ORDER.filter((d) => dayFacts(week[d]).working);
  if (days.length === 0) return branch ? __('No shifts at your locations', 'minpin') : __('No working hours yet', 'minpin');
  const total = days.reduce<number>((sum, d) => sum + dayFacts(week[d]).minutes, 0);
  return sprintf(
    branch
      /* translators: 1: hours, 2: days of the week. */
      ? __('%1$s a week at your locations, %2$s', 'minpin')
      /* translators: 1: hours, 2: days of the week. */
      : __('%1$s a week, %2$s', 'minpin'),
    hoursLabel(total),
    daysLabel([...days]),
  );
}

/**
 * The "Working this day" switch. The place stays on the day either way: a scoped viewer may keep
 * a location that is on their schedule but not add one, so losing it would be final for them.
 * On a colleague (`branch`) "off" only takes the shifts away: a day off would close the day at the
 * locations of other managers too. Time elsewhere is never touched.
 */
export function setWorking(blocks: ScheduleBlock[], working: boolean, defaultLocationId: number | null, branch = false): ScheduleBlock[] {
  const elsewhere = blocks.filter((b) => b.restricted);
  if (!working && branch) return elsewhere;
  const location = blocks.find((b) => b.location_id !== null)?.location_id ?? defaultLocationId;
  return [...elsewhere, { ...newBlock(location), type: working ? 'work' : 'day_off' }];
}

/** A day off set outside the viewer's locations: no shift may be put on it. */
export const closedElsewhere = (blocks: ScheduleBlock[]): boolean => blocks.some((b) => b.restricted && b.type === 'day_off');

export function copyToWeekdays(week: WeekData, from: number): WeekData {
  const next = { ...week };
  for (const day of WEEKDAYS) {
    if (day === from || closedElsewhere(week[day])) continue;
    next[day] = [
      ...week[day].filter((b) => b.restricted),
      ...week[from].filter((b) => !b.restricted).map((b) => ({ ...b, key: newBlock().key })),
    ];
  }
  return next;
}
