// src/Frontend/AdminApp/web/features/schedules/schedule-schema.ts
import { __ } from '@wordpress/i18n';
import { z } from 'zod';

// Matches ScheduleEntry::toArray() from REST API response
export const scheduleEntrySchema = z.object({
  id: z.number().nullable(),
  employee_id: z.number(),
  location_id: z.number().nullable(),
  day_of_week: z.number().min(0).max(6).nullable(),
  start_date: z.string().nullable(),
  end_date: z.string().nullable(),
  start_time: z.string().nullable(),
  end_time: z.string().nullable(),
  type: z.enum(['work', 'break', 'lunch', 'day_off']),
  /** A colleague's time outside the viewer's locations (BranchSchedule): shown, never sent back. */
  restricted: z.boolean().optional(),
});

export type ScheduleEntry = z.infer<typeof scheduleEntrySchema>;

// Client-side block for editing (one time block within a day)
export interface ScheduleBlock {
  key: string;
  type: 'work' | 'break' | 'lunch' | 'day_off';
  start_time: string; // HH:MM
  end_time: string;   // HH:MM
  location_id: number | null;
  restricted?: boolean;
}

// WeekData: blocks grouped by day_of_week (0=Sun, 1=Mon, ..., 6=Sat)
export type WeekData = Record<number, ScheduleBlock[]>;

// Day ordering: Mon-first display
export const DAYS_ORDER = [1, 2, 3, 4, 5, 6, 0] as const;
export const DAY_NAMES: Record<number, string> = {
  0: __('Sun', 'minpin'), 1: __('Mon', 'minpin'), 2: __('Tue', 'minpin'), 3: __('Wed', 'minpin'), 4: __('Thu', 'minpin'), 5: __('Fri', 'minpin'), 6: __('Sat', 'minpin'),
};

export const BLOCK_TYPE_LABELS: Record<string, string> = {
  work: __('Work', 'minpin'),
  break: __('Break', 'minpin'),
  lunch: __('Lunch', 'minpin'),
  day_off: __('Day Off', 'minpin'),
};

let blockKeyCounter = 0;

export function createEmptyWeek(): WeekData {
  return { 0: [], 1: [], 2: [], 3: [], 4: [], 5: [], 6: [] };
}

export function newBlock(defaultLocationId: number | null = null): ScheduleBlock {
  return {
    key: String(++blockKeyCounter),
    type: 'work',
    start_time: '09:00',
    end_time: '18:00',
    location_id: defaultLocationId,
  };
}

// Convert API entries → WeekData for editing
export function entriesToWeekData(entries: ScheduleEntry[]): WeekData {
  const week = createEmptyWeek();
  for (const entry of entries) {
    if (entry.day_of_week == null) continue; // skip dated exceptions
    const block: ScheduleBlock = {
      key: String(++blockKeyCounter),
      type: entry.type,
      start_time: entry.start_time ? entry.start_time.substring(0, 5) : '09:00',
      end_time: entry.end_time ? entry.end_time.substring(0, 5) : '18:00',
      location_id: entry.location_id,
      ...(entry.restricted ? { restricted: true } : {}),
    };
    week[entry.day_of_week].push(block);
  }
  for (const blocks of Object.values(week)) blocks.sort((a, b) => a.start_time.localeCompare(b.start_time));
  return week;
}

// Convert WeekData → API entries array for POST
export function weekDataToEntries(weekData: WeekData): Array<{
  day_of_week: number;
  location_id: number | null;
  start_time: string | null;
  end_time: string | null;
  type: string;
}> {
  const entries: Array<{
    day_of_week: number;
    location_id: number | null;
    start_time: string | null;
    end_time: string | null;
    type: string;
  }> = [];
  for (const [dayStr, blocks] of Object.entries(weekData)) {
    const day = Number(dayStr);
    for (const block of blocks) {
      if (block.restricted) continue;
      entries.push({
        day_of_week: day,
        location_id: block.location_id,
        start_time: block.type === 'day_off' ? null : block.start_time + ':00',
        end_time: block.type === 'day_off' ? null : block.end_time + ':00',
        type: block.type,
      });
    }
  }
  return entries;
}
