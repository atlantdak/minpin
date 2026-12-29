import { z } from 'zod';
import { BookingStatusEnum } from './booking.schema';

/**
 * Canonical shape of GET minpin/v1/reports/overview. The dashboard
 * widgets consume these display-ready values verbatim. `status` is the real
 * booking FSM status (rendered via bookingStatusTone), not a lossy bucket.
 * `capacity` is null until a real utilization service exists (Option A).
 * `revenue7d` / `activities` are null when the viewer may not read payments / the activity log.
 */
export const DeltaKindEnum = z.enum(['up', 'down', 'flat']);

export const KpiCardSchema = z.object({
  id: z.string(),
  label: z.string(),
  value: z.string(),
  delta: z.object({ text: z.string(), kind: DeltaKindEnum }).optional(),
});

export const RevenuePointSchema = z.object({
  date: z.string(),
  revenue: z.number(),
});

export const CapacitySchema = z.object({
  booked: z.number(),
  open: z.number(),
  percentBooked: z.number(),
});

export const OverviewBookingRowSchema = z.object({
  id: z.string(),
  booking_id: z.number(),
  customer: z.object({ name: z.string(), initials: z.string() }),
  service: z.string(),
  employee: z.string().optional(),
  at: z.string(),
  price: z.string(),
  status: BookingStatusEnum,
});

export const OverviewScheduleEntrySchema = z.object({
  id: z.string(),
  booking_id: z.number(),
  time: z.string(),
  customer: z.string(),
  service: z.string(),
  duration: z.number(),
  employeeInitials: z.string(),
  status: BookingStatusEnum,
});

export const OverviewActivityEntrySchema = z.object({
  id: z.string(),
  actor: z.object({ name: z.string(), initials: z.string(), avatarUrl: z.string().optional() }),
  action: z.string(),
  /** What it is about, e.g. "booking.cancelled". Picks the icon only. */
  kind: z.string().optional(),
  at: z.string(),
});

/** Minutes from midnight in the site's time zone. */
const Minute = z.number().int().min(0).max(1440);

export const BoardHoursSchema = z.object({ start: Minute, end: Minute, location_id: z.number().nullable() });

export const BoardEmployeeSchema = z.object({
  id: z.number(),
  name: z.string(),
  initials: z.string(),
  /** null, with `hours`: a colleague whose hours the viewer may not see. */
  day_off: z.boolean().nullable(),
  hours: z.array(BoardHoursSchema).nullable(),
});

export const BoardVisitSchema = z.object({
  id: z.number(),
  booking_id: z.number(),
  employee_id: z.number(),
  location_id: z.number().nullable(),
  start: Minute,
  end: Minute,
  customer: z.string(),
  service: z.string(),
  status: BookingStatusEnum,
});

export const WaitingRowSchema = z.object({
  kind: z.enum(['confirm', 'unpaid']),
  booking_id: z.number(),
  customer: z.string(),
  service: z.string(),
  at: z.string(),
  amount: z.string(),
});

/**
 * Today by employee, what waits for an answer, and the numbers beside the links
 * (OverviewBoardService). null = the viewer may not read it, never "zero".
 */
export const OverviewBoardSchema = z.object({
  date: z.string(),
  now: Minute,
  visits_by_day: z.array(z.object({ date: z.string(), visits: z.number() })),
  employees: z.array(BoardEmployeeSchema),
  locations: z.array(z.object({ id: z.number(), name: z.string() })),
  visits: z.array(BoardVisitSchema),
  booked_minutes: z.number().nullable(),
  working_minutes: z.number().nullable(),
  pending_since: z.string().nullable(),
  waiting: z.array(WaitingRowSchema),
  /** Today's bookings with money still to take, all of them (`waiting` holds the first few). */
  to_collect: z.object({ bookings: z.number(), amount: z.string() }).nullable(),
  /** Bookings with a visit in the last seven days (today included) that were lost. */
  missed7d: z.object({ cancelled: z.number(), no_show: z.number() }).nullable(),
  revenue_previous7d: z.number().nullable(),
  new_customers: z.object({ count: z.number(), previous: z.number() }).nullable(),
  totals: z.object({
    upcoming: z.number(),
    services: z.number().nullable(),
    employees: z.number().nullable(),
    working_today: z.number().nullable(),
    customers: z.number().nullable(),
  }),
  /** First-run steps; null once there is a booking or when the viewer cannot do them. */
  setup: z.object({ service: z.boolean(), employee: z.boolean(), hours: z.boolean(), form: z.boolean() }).nullable(),
});

export const RevenueRangeSchema = z.object({ points: z.array(RevenuePointSchema) });

export const OverviewDataSchema = z
  .object({
    kpis: z.array(KpiCardSchema),
    revenue7d: z.array(RevenuePointSchema).nullable(),
    capacity: CapacitySchema.nullable(),
    recentBookings: z.array(OverviewBookingRowSchema),
    schedule: z.array(OverviewScheduleEntrySchema),
    activities: z.array(OverviewActivityEntrySchema).nullable(),
    board: OverviewBoardSchema.optional(),
  })
  .passthrough();

export type DeltaKind = z.infer<typeof DeltaKindEnum>;
export type KpiCardData = z.infer<typeof KpiCardSchema>;
export type RevenuePoint = z.infer<typeof RevenuePointSchema>;
export type CapacityData = z.infer<typeof CapacitySchema>;
export type OverviewBookingRow = z.infer<typeof OverviewBookingRowSchema>;
export type OverviewScheduleEntry = z.infer<typeof OverviewScheduleEntrySchema>;
export type OverviewActivityEntry = z.infer<typeof OverviewActivityEntrySchema>;
export type OverviewData = z.infer<typeof OverviewDataSchema>;
export type OverviewBoard = z.infer<typeof OverviewBoardSchema>;
export type BoardEmployee = z.infer<typeof BoardEmployeeSchema>;
export type BoardVisit = z.infer<typeof BoardVisitSchema>;
export type WaitingRow = z.infer<typeof WaitingRowSchema>;
