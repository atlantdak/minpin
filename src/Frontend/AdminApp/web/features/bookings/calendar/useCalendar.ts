// useCalendar.ts — GET /calendar: the visits of a range of site days and who works then.
import { useQuery } from '@tanstack/react-query';
import { z } from 'zod';
import { useRestClient } from '@web/providers/RestClientProvider';
import { BookingStatusEnum } from '@core/schemas/booking.schema';

/** The calendar stays open at the front desk all day: new bookings show up by themselves. */
const REFRESH_MS = 60_000;

const SpanSchema = z.object({ start: z.number(), end: z.number() });

const VisitSchema = z.object({
  id: z.number(),
  booking_id: z.number(),
  employee_id: z.number(),
  service_id: z.number(),
  location_id: z.number().nullable(),
  /** Site wall time, "Y-m-dTHH:MM". */
  start: z.string(),
  end: z.string(),
  start_gmt: z.string(),
  /** The real length; the wall times differ from it when the clocks change. */
  minutes: z.number(),
  people: z.number(),
  status: BookingStatusEnum,
  customer: z.string(),
});

const PersonDaySchema = z.object({
  date: z.string(),
  day_off: z.boolean(),
  work: z.array(SpanSchema),
  breaks: z.array(SpanSchema.extend({ type: z.enum(['break', 'lunch']) })),
});

const NamedSchema = z.object({ id: z.number(), name: z.string() });

export const CalendarSchema = z.object({
  visits: z.array(VisitSchema),
  /** days: null when the hours are not known to the viewer or not asked for (a month). */
  employees: z.array(NamedSchema.extend({ days: z.array(PersonDaySchema).nullable() })),
  /** Periods that differ from the usual week. employee_id 0: closed, and name is the location, empty for all. */
  dates: z.array(z.object({
    employee_id: z.number(), name: z.string(), type: z.enum(['day_off', 'hours']), start_date: z.string(), end_date: z.string(),
  })),
  /** The days on which none of the shown people works. */
  nobody_works: z.array(z.string()).default([]),
  services: z.array(NamedSchema),
  locations: z.array(NamedSchema),
  /** Too many visits: from this day on some are missing. */
  incomplete_from: z.string().nullable(),
});

export type CalendarData = z.infer<typeof CalendarSchema>;
export type CalendarVisit = z.infer<typeof VisitSchema>;
export type CalendarPersonDay = z.infer<typeof PersonDaySchema>;
export type CalendarDates = CalendarData['dates'][number];
export type CalendarPerson = CalendarData['employees'][number];

export interface CalendarFilters {
  employee_id?: number;
  location_id?: number;
  service_id?: number;
  status?: string[];
}

export function useCalendar(from: string, to: string, filters: CalendarFilters) {
  const client = useRestClient();
  const query = new URLSearchParams({ from, to });
  for (const key of ['employee_id', 'location_id', 'service_id'] as const) {
    if (filters[key]) query.set(key, String(filters[key]));
  }
  for (const status of filters.status ?? []) query.append('status[]', status);
  const path = `/calendar?${query.toString()}`;
  // No placeholder from another range: its days would look empty. The key starts with "bookings", so
  // every change of a booking refreshes the calendar too.
  return useQuery({
    queryKey: ['bookings', 'calendar', path],
    queryFn: async () => CalendarSchema.parse(await client.get<unknown>(path)),
    refetchInterval: REFRESH_MS,
  });
}
