// viewProps.ts — what every calendar view gets from the page.
import type { Block } from './calendarLayout';
import type { CalendarData, CalendarVisit } from './useCalendar';
import type { Names } from './visitWords';

/** Where a visit goes or a new one starts. */
export interface Place {
  day: string;
  /** null: only the day is known. */
  minute: number | null;
  employeeId: number | null;
}

export interface CalendarViewProps {
  data: CalendarData;
  names: Names;
  /** Site day and minute right now. */
  today: string;
  minute: number;
  timeZone: string;
  timeFormat: string;
  locale: string;
  onOpen: (block: Block, opener: HTMLElement) => void;
  onOpenDay: (day: string, employeeId?: number) => void;
  /** Absent for a viewer who may not change bookings. */
  onNew?: (place: Place) => void;
  onMove?: (visit: CalendarVisit, place: Place & { minute: number; employeeId: number }) => void;
}
