// Dates that differ from the usual week: /schedules/exceptions. employee_id 0 is everyone.
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { __, sprintf } from '@wordpress/i18n';
import { ApiError } from '@core/api/restClient';
import { useRestClient } from '@web/providers/RestClientProvider';
import { EMPLOYEE_LOCATIONS_KEY } from '@/features/bookings/employee-locations';
import { BLOCK_TYPE_LABELS, newBlock, type ScheduleBlock } from './schedule-schema';
import type { LocationOption } from './schedule-queries';
import { wallRange } from '@core/time/siteClock';

export const EVERYONE = 0;
const PATH = '/schedules/exceptions';
const KEY = 'schedule-exceptions';

export interface ExceptionHour {
  type: 'work' | 'break' | 'lunch';
  start_time: string;
  end_time: string;
  location_id: number | null;
  restricted?: boolean;
}

export interface ScheduleException {
  /** null: a colleague's hours, shown in part. */
  id: number | null;
  employee_id: number;
  /** Of a closure: the location that is closed; null for the whole business. */
  location_id: number | null;
  start_date: string;
  end_date: string;
  type: 'day_off' | 'hours';
  hours: ExceptionHour[];
}

export type ExceptionDraft = Omit<ScheduleException, 'id'> & { id?: number | null; confirm?: boolean };

export interface AffectedVisit {
  /** null when the viewer may not open the booking. */
  booking_id: number | null;
  start_gmt: string;
  service: string;
  employee: string;
  customer: string | null;
}

export interface Affected { total: number; visits: AffectedVisit[]; }

/** The bookings a refused save would leave without working time; null for any other error. */
export function affectedBy(error: unknown): Affected | null {
  return error instanceof ApiError && error.code === 'minpin_schedule_has_bookings' ? error.data as unknown as Affected : null;
}

export function useExceptions(employeeId: number | null) {
  const client = useRestClient();
  return useQuery({
    queryKey: [KEY, employeeId],
    queryFn: () => client.get<ScheduleException[]>(`${PATH}?employee_id=${employeeId}`),
    enabled: employeeId != null && employeeId > 0,
  });
}

function useRefresh() {
  const queryClient = useQueryClient();
  return () => {
    for (const key of [[KEY], [EMPLOYEE_LOCATIONS_KEY], ['availability'], ['overview'], ['bookings', 'calendar']]) void queryClient.invalidateQueries({ queryKey: key });
  };
}

export function useSaveException() {
  const client = useRestClient();
  return useMutation({
    mutationFn: ({ id, ...body }: ExceptionDraft) =>
      (id ? client.put<ScheduleException>(`${PATH}/${id}`, body) : client.post<ScheduleException>(PATH, body)),
    onSuccess: useRefresh(),
  });
}

export function useDeleteException() {
  const client = useRestClient();
  return useMutation({
    mutationFn: ({ id, employee_id }: ScheduleException) => client.delete(`${PATH}/${id}?employee_id=${employee_id}`),
    onSuccess: useRefresh(),
  });
}

/** "Fri, 1 Jan 2027" or both ends of a period. The dates have no time zone: read at noon UTC. */
export function datesLabel(from: string, to: string, locale: string): string {
  const day = (date: string) => new Intl.DateTimeFormat(locale, { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' })
    .format(new Date(`${date}T12:00:00Z`));
  return from === to ? day(from) : `${day(from)} – ${day(to)}`;
}

const hhmm = (time: string) => time.slice(0, 5);

/** What happens on the dates: "Day off", "10:00–14:00 · Lunch 12:00–12:30", "Closed: Downtown". */
export function exceptionLabel(e: ScheduleException, locations: LocationOption[]): string {
  if (e.employee_id === EVERYONE) {
    const place = locations.find((l) => l.id === e.location_id)?.name;
    if (e.location_id === null) return __('Closed for everyone', 'minpin');
    /* translators: %s: name of a location. */
    return place ? sprintf(__('Closed: %s', 'minpin'), place) : __('A location is closed', 'minpin');
  }
  if (e.type === 'day_off') return __('Day off', 'minpin');
  return e.hours.map((h) => {
    const time = hhmm(h.start_time) === '00:00' && hhmm(h.end_time) === '24:00' ? __('All day', 'minpin') : wallRange(h.start_time, h.end_time);
    if (h.restricted) return h.type === 'work' ? `${__('Busy elsewhere', 'minpin')} ${time}` : `${BLOCK_TYPE_LABELS[h.type]} ${time}`;
    const place = locations.length > 1 ? locations.find((l) => l.id === h.location_id)?.name : undefined;
    return `${h.type === 'work' ? '' : `${BLOCK_TYPE_LABELS[h.type]} `}${time}${place ? ` (${place})` : ''}`;
  }).join(' · ');
}

export const hoursToBlocks = (hours: ExceptionHour[]): ScheduleBlock[] =>
  hours.map((h) => ({ ...newBlock(h.location_id), type: h.type, start_time: hhmm(h.start_time), end_time: hhmm(h.end_time) }));

export const blocksToHours = (blocks: ScheduleBlock[]): ExceptionHour[] =>
  blocks.map((b) => ({ type: b.type as ExceptionHour['type'], start_time: b.start_time, end_time: b.end_time, location_id: b.location_id }));
