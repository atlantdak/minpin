// src/Frontend/AdminApp/web/features/bookings/descriptor.ts
import { __ } from '@wordpress/i18n';
import { z } from 'zod';
import type { FeatureDescriptor } from '@web/features/FeatureDescriptor';
import { BookingsFeature } from './BookingsFeature';
import { BookingOriginFilterEnum, BookingStatusEnum, PaymentFilterEnum } from '@core/schemas/booking.schema';

/**
 * Shared filter params accepted by the list view URL schema.
 * Mirrors BookingFilterParams from spec §4.1 (M2 will add the full Zod schema
 * to booking.schema.ts; this is a lightweight URL-safe subset for routing).
 * All values come from URL searchParams so they arrive as strings — coerce as needed.
 *
 * Fix 2: status tightened to BookingStatusEnum membership so any
 *   unrecognised string fails schema validation and is dropped by per-field parse.
 * Fix 5: min_total/max_total validated as decimal strings
 *   (digits with optional 2-decimal fraction) so "abc" is rejected.
 */
export const BookingsListParamsSchema = z.object({
  search:         z.string().optional(),
  // Fix 2: accept only known BookingStatus values (single or array)
  status:         z.union([BookingStatusEnum, z.array(BookingStatusEnum)]).optional(),
  // Task 1: relative visit-date filter (FiltersPanel's "Visit date" chips).
  // Wins over slot_from/slot_to — see bookingDateRange.ts#toBookingRequestParams.
  when:           z.enum(['upcoming', 'today', 'tomorrow', 'next7', 'past']).optional(),
  // Date-only, kept for hand-edited URLs / saved views — the
  // request boundary (site-zone start/end of day) is computed at request time.
  slot_from:      z.string().regex(/^\d{4}-\d{2}-\d{2}$/).optional(),
  slot_to:        z.string().regex(/^\d{4}-\d{2}-\d{2}$/).optional(),
  employee_id:    z.coerce.number().int().positive().optional(),
  service_id:     z.coerce.number().int().positive().optional(),
  location_id:    z.coerce.number().int().positive().optional(),
  // Task 9: filters a customer's own bookings list (GET /bookings?customer_id=N,
  // PHP: BookingFilterBuilder::fromRequest()). Not surfaced in the bookings list's
  // own filter UI (FiltersPanel doesn't offer it) — only useBookings()
  // callers that pass it explicitly (CustomerDetailView.tsx) use this field.
  customer_id:    z.coerce.number().int().positive().optional(),
  after:          z.string().optional(),
  before:         z.string().optional(),
  coupon_code:    z.string().optional(),
  // Fix 5: only accept decimal strings (e.g. "50", "50.00", "9.9") — "abc" is rejected
  min_total:      z.string().regex(/^\d+(\.\d{1,2})?$/, __('Must be a positive decimal number', 'minpin')).optional(),
  max_total:      z.string().regex(/^\d+(\.\d{1,2})?$/, __('Must be a positive decimal number', 'minpin')).optional(),
  // Task 4: single value or array — the page comma-splits a URL string like `status`.
  payment_status: z.union([PaymentFilterEnum, z.array(PaymentFilterEnum)]).optional(),
  origin:         z.union([BookingOriginFilterEnum, z.array(BookingOriginFilterEnum)]).optional(),
  page:           z.coerce.number().int().positive().optional(),
  per_page:       z.coerce.number().int().positive().optional(),
  orderby:        z.enum(['id', 'date_created_gmt', 'status', 'total', 'visit_start']).optional(),
  order:          z.enum(['asc', 'desc']).optional(),
});

export type BookingFilterParams = z.infer<typeof BookingsListParamsSchema>;

/**
 * Detail view: no required params — the booking ID is carried in route.entityId
 * (mapped from ?id=N in the URL serializer). Filter params are preserved in
 * route.params so back-to-list can restore them.
 */
const detailParams = z.object({}).passthrough();

/**
 * New booking view: the customer it is for, when opened from their card; date, time and with (the
 * employee), when opened from a place in the calendar, together with the calendar to go back to.
 */
const newParams = z.object({
  customer_id: z.coerce.number().int().positive().optional().catch(undefined),
}).passthrough();

/**
 * Permissive URL schema for the `list` view used by the descriptor / parseRoute.
 *
 * parseRoute (RouterProvider) runs at SPA boot time on every reload. Using the
 * strict BookingsListParamsSchema there is wrong: any single bad URL field
 * (e.g. status=confirmed,pending — comma-serialized array; or a hand-edited
 * slot_from) would throw `invalid-params` and block the whole route from
 * mounting. Strict per-field validation already happens *inside*
 * BookingsListPage, where bad fields are gracefully dropped — so the
 * descriptor only needs to accept that the URL has *some* params.
 */
const listParams = z.object({}).passthrough();

export const bookingsDescriptor = {
  moduleId: 'bookings',
  component: BookingsFeature,
  views: {
    list:   { params: listParams },
    // As lenient as the list: CalendarPage drops what it cannot read.
    calendar: { params: listParams },
    detail: { params: detailParams },
    new:    { params: newParams },
  },
} as const satisfies FeatureDescriptor<Record<string, { params: z.ZodSchema }>>;
