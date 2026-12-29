import { __ } from '@core/i18n';
import { z } from 'zod';
import { PaymentEntitySchema, RefundEntitySchema } from './payment.schema';

// ─── Status enums ────────────────────────────────────────────────────────────

/**
 * 9-state WC-aligned FSM enum.
 * Mirror of PHP BookingStatus enum in src/Modules/Appointment/Enums/BookingStatus.php.
 * Parity enforced by tests/js/schemas/bookingFsmParity.test.ts.
 */
export const BookingStatusEnum = z.enum([
  'draft',
  'pending',
  'on-hold',
  'confirmed',
  'completed',
  'no-show',
  'cancelled',
  'failed',
  'refunded',
]);
export type BookingStatus = z.infer<typeof BookingStatusEnum>;

/**
 * Computed booking-level payment filter/summary status (distinct from the
 * 5-state Payment entity FSM below). Mirrors PaymentAggregationService's
 * `status` output and BookingFilterBuilder::PAYMENT_STATUSES (PHP).
 * Used both by the entity's `payment_status` field and by the list filter's
 * `payment_status` URL param (single value or array — Task 4).
 */
export const PaymentFilterEnum = z.enum([
  'unpaid',
  'partial',
  'paid',
  'partially_refunded',
  'refunded',
]);
export type PaymentFilterStatus = z.infer<typeof PaymentFilterEnum>;

/** Where a booking came from, as the list filter takes it; "unknown" is a booking without a recorded origin. */
export const BookingOriginFilterEnum = z.enum(['form', 'staff', 'api', 'unknown']);
export type BookingOriginFilter = z.infer<typeof BookingOriginFilterEnum>;

const BookingCancellationSchema = z.object({
  by: z.string(),
  /** Null for anybody but staff, and for a deleted account. */
  user_name: z.string().nullable(),
  reason: z.string(),
  note: z.string(),
  show_to_customer: z.boolean(),
});
export type BookingCancellation = z.infer<typeof BookingCancellationSchema>;

/** What staff may say when cancelling. */
export type CancellationInput = Pick<BookingCancellation, 'reason' | 'note' | 'show_to_customer'>;

/**
 * 5-state payment FSM (booking-core §1.2).
 */
export const PaymentStatusEnum = z.enum([
  'pending',
  'processing',
  'completed',
  'failed',
  'cancelled',
]);
export type PaymentStatus = z.infer<typeof PaymentStatusEnum>;

// ─── FSM transition matrix ───────────────────────────────────────────────────

/**
 * Client-side FSM transition matrix.
 * Mirrors PHP BookingStatus::allowedTransitions() — parity enforced by
 * tests/js/schemas/bookingFsmParity.test.ts against a generated PHP fixture.
 *
 * Source of truth: src/Modules/Appointment/Enums/BookingStatus.php
 * Spec reference: booking-core §1.1 / plan spec §13.1
 */
export const BOOKING_TRANSITIONS: Record<BookingStatus, BookingStatus[]> = {
  draft:     ['pending', 'on-hold', 'confirmed', 'cancelled'],
  pending:   ['on-hold', 'confirmed', 'cancelled', 'failed'],
  'on-hold': ['confirmed', 'cancelled', 'failed'],
  confirmed: ['pending', 'completed', 'no-show', 'cancelled', 'refunded'],
  completed: ['confirmed', 'refunded'],
  'no-show': ['confirmed', 'completed', 'refunded'],
  cancelled: ['pending', 'refunded'],
  failed:    ['pending', 'cancelled'],
  refunded:  ['pending'],
};

/**
 * Status family and border style for the TailAdmin redesign.
 * family: 'active' | 'attention' | 'inactive'
 * borderStyle: 'solid' | 'soft' | 'dashed' | 'dotted'
 */
export type StatusFamily = 'active' | 'attention' | 'inactive';
export type StatusBorderStyle = 'solid' | 'soft' | 'dashed' | 'dotted';

/**
 * Display metadata for each booking status.
 * Used by StatusBadge to render label, color class, and optional icon.
 * Color is NOT the sole indicator — text label always rendered.
 * family/borderStyle used by TailAdmin redesign components.
 *
 * Source of truth for labels: BookingStatus::label() in
 * src/Modules/Appointment/Enums/BookingStatus.php.
 * Colors are semantic abstractions over the PHP hex values from
 * BookingStatus::color() (e.g. #5bc0de → 'cyan', #337ab7 → 'blue').
 * Icons omitted in M2 — deferred to M7 per spec §9.11 (line 1057).
 */
export const BOOKING_STATUS_META: Record<BookingStatus, { label: string; color: string; icon?: string; family: StatusFamily; borderStyle: StatusBorderStyle }> = {
  draft:     { label: __('Draft', 'minpin'),     color: 'gray',   family: 'inactive',  borderStyle: 'dashed' },
  pending:   { label: __('Pending', 'minpin'),   color: 'yellow', family: 'attention', borderStyle: 'soft'   },
  'on-hold': { label: __('On Hold', 'minpin'),   color: 'cyan',   family: 'attention', borderStyle: 'dashed' },
  confirmed: { label: __('Confirmed', 'minpin'), color: 'green',  family: 'active',    borderStyle: 'solid'  },
  completed: { label: __('Completed', 'minpin'), color: 'blue',   family: 'active',    borderStyle: 'solid'  },
  'no-show': { label: __('No Show', 'minpin'),   color: 'slate',  family: 'attention', borderStyle: 'dotted' },
  cancelled: { label: __('Cancelled', 'minpin'), color: 'red',    family: 'inactive',  borderStyle: 'soft'   },
  failed:    { label: __('Failed', 'minpin'),    color: 'rose',   family: 'attention', borderStyle: 'dashed' },
  refunded:  { label: __('Refunded', 'minpin'),  color: 'purple', family: 'inactive',  borderStyle: 'dotted' },
};

export const bookingStatusFamily = (s: BookingStatus): StatusFamily => BOOKING_STATUS_META[s].family;
export const bookingStatusBorderStyle = (s: BookingStatus): StatusBorderStyle => BOOKING_STATUS_META[s].borderStyle;

/**
 * Primary next-status heuristic for FsmActionBar.
 * Maps each status to the one "forward" transition to highlight as the primary action.
 * Terminal-ish statuses (completed, no-show, cancelled, refunded) have no primary.
 */
const PRIMARY_NEXT: Partial<Record<BookingStatus, BookingStatus>> = {
  draft:     'pending',
  pending:   'confirmed',
  'on-hold': 'confirmed',
  confirmed: 'completed',
  failed:    'pending',
};

/**
 * Returns the primary (forward) transition target for a given status, or null if none.
 */
export const primaryTransition = (status: BookingStatus): BookingStatus | null =>
  PRIMARY_NEXT[status] ?? null;

/**
 * Human-readable action-button labels for each target BookingStatus.
 * Used by FsmActionBar to label transition buttons.
 */
export const BOOKING_TRANSITION_LABELS = {
  draft:     __('Save as draft', 'minpin'),
  pending:   __('Restore as Pending', 'minpin'),
  'on-hold': __('Put on hold', 'minpin'),
  confirmed: __('Confirm', 'minpin'),
  completed: __('Mark completed', 'minpin'),
  'no-show': __('Mark no-show', 'minpin'),
  cancelled: __('Cancel', 'minpin'),
  failed:    __('Mark failed', 'minpin'),
  refunded:  __('Mark refunded', 'minpin'),
} as const satisfies Record<BookingStatus, string>;

/**
 * Success toast messages for each FSM target status.
 * Used by FsmActionBar after a successful transition mutation.
 */
export const TRANSITION_SUCCESS_MSG: Record<BookingStatus, string> = {
  draft:     __('Booking saved as draft', 'minpin'),
  pending:   __('Booking restored as pending', 'minpin'),
  'on-hold': __('Booking put on hold', 'minpin'),
  confirmed: __('Booking confirmed ✓', 'minpin'),
  completed: __('Booking marked completed ✓', 'minpin'),
  'no-show': __('Booking marked no-show', 'minpin'),
  cancelled: __('Booking cancelled', 'minpin'),
  failed:    __('Booking marked failed', 'minpin'),
  refunded:  __('Booking marked refunded', 'minpin'),
};

/**
 * Returns true if a transition from `from` to `to` is allowed by the FSM matrix.
 */
export function isAllowedTransition(from: BookingStatus, to: BookingStatus): boolean {
  return BOOKING_TRANSITIONS[from].includes(to);
}

/**
 * Returns the allowed transition targets for a given status.
 * Returns empty array for terminal statuses.
 */
export function getAllowedTransitions(status: BookingStatus): BookingStatus[] {
  return BOOKING_TRANSITIONS[status];
}

// ─── Nested entity schemas ───────────────────────────────────────────────────

/**
 * Customer snapshot nested in a booking response (`customer` field).
 * Mirrors BookingsSerializer::toArray() (customer.id + name + email + phone).
 * - `id` is present in view/edit contexts (nullable for anonymous bookings).
 * - `email`/`phone` are absent when the viewer lacks `minpin_read_customers_pii`
 *   (FieldGateFilter removes the key) and null when the stored value is empty
 *   (serializer normalizes '' → null).
 */
const CustomerSnapshotSchema = z.object({
  id: z.number().nullable().optional(),
  name: z.string(),
  email: z.string().nullable().optional(),
  phone: z.string().nullable().optional(),
}).passthrough();

/**
 * The customer PROFILE embedded by GET /bookings/{id}?_embed=true (spec F45) — not the snapshot.
 * BookingCustomerEmbedProvider returns {id, name, email, phone} (email/phone gated by
 * `minpin_read_customers_pii`); EmbedResolver wraps it in a one-element array.
 */
const EmbeddedCustomerSchema = z.object({
  id: z.number().nullable().optional(),
  name: z.string(),
  email: z.string().nullable().optional(),
  phone: z.string().nullable().optional(),
}).passthrough();

const ReservationSchema = z.object({
  id: z.number(),
  booking_id: z.number(),
  service_id: z.number(),
  employee_id: z.number(),
  location_id: z.number().nullable().optional(),
  // Resolved human-readable labels; null when unresolved.
  service_name: z.string().nullable().optional(),
  employee_name: z.string().nullable().optional(),
  location_name: z.string().nullable().optional(),
  date: z.string().regex(/^\d{4}-\d{2}-\d{2}$/),
  start_time: z.string().regex(/^\d{2}:\d{2}$/),
  end_time: z.string().regex(/^\d{2}:\d{2}$/),
  timezone: z.string(),
  timezone_source: z.string(),
  start_gmt: z.string(),
  end_gmt: z.string(),
  capacity: z.number().int().positive(),
  price: z.string(),
  currency: z.string().length(3),
});

// Payments and refunds nested in GET /bookings/{id} are exactly the objects GET /payments/{id} and
// GET /refunds/{id} return in view context (spec F46), so BookingEntitySchema parses them with
// PaymentEntitySchema / RefundEntitySchema instead of keeping a looser copy here.

const TotalsSchema = z.object({
  subtotal: z.string(),
  discount: z.string(),
  tax: z.string(),
  total: z.string(),
});

/** One line of the "History" card (BookingHistory). `action` is a booking status when it changed. */
const ActivityLogEntrySchema = z.object({
  id: z.number(),
  action: z.string(),
  description: z.string().optional(),
  user_name: z.string().nullable().optional(),
  created_at: z.string(),
}).passthrough();

// ─── Full booking entity (§2.2) ──────────────────────────────────────────────

/**
 * The card of one add-on on the page of a booking. A button sends POST to its path inside minpin/v1;
 * with `file` it asks for the path with GET and saves the answer.
 */
export const AddonActionsSchema = z.object({
  title: z.string(),
  failed: z.boolean(),
  items: z.array(z.object({
    label: z.string(),
    status: z.string(),
    tone: z.enum(['success', 'warning', 'error', 'info', 'neutral']),
    links: z.array(z.object({ label: z.string(), url: z.string() })),
    buttons: z.array(z.object({ label: z.string(), path: z.string(), opens: z.boolean(), file: z.boolean() })),
  })),
});
export type AddonActions = z.infer<typeof AddonActionsSchema>;

/**
 * Full booking entity schema — matches the GET /bookings/{id}?_embed=true response.
 * Also valid for list items (which omit reservations[], payments[], refunds[], _embedded).
 * Uses .passthrough() for forward-compatibility with API additions.
 */
export const BookingEntitySchema = z.object({
  id: z.number(),
  uid: z.string(),
  status: BookingStatusEnum,
  customer_id: z.number().nullable(),
  customer: CustomerSnapshotSchema,
  reservations: z.array(ReservationSchema).optional(),
  // GET /bookings/{id} only, and only for minpin_read_payments (F46); the list never carries them.
  payments: z.array(PaymentEntitySchema).optional(),
  refunds: z.array(RefundEntitySchema).optional(),
  totals: TotalsSchema,
  currency: z.string().length(3),
  coupon_id: z.number().nullable().optional(),
  coupon_code: z.string().nullable().optional(),
  payment_status: PaymentFilterEnum,
  // Edit context. The internal note is never shown to the customer.
  customer_notes: z.string().nullable().optional(),
  internal_notes: z.string().nullable().optional(),
  // BookingsSerializer::toGmtString() returns null for an empty timestamp (F41).
  date_created: z.string().nullable().optional(),
  date_created_gmt: z.string().nullable().optional(),
  date_modified: z.string().nullable().optional(),
  date_modified_gmt: z.string().nullable().optional(),
  date_paid_gmt: z.string().nullable().optional(),
  terms_accepted_gmt: z.string().nullable().optional(),
  // Null: not recorded. A string, not an enum: a newer code must not break the list.
  origin: z.string().nullable().optional(),
  // Edit context: the name of the user who added the booking.
  created_by: z.string().nullable().optional(),
  cancellation: BookingCancellationSchema.nullable().optional(),
  // From add-ons: GET /bookings/{id} only, and only for minpin_read_customers_pii.
  addon_details: z.array(z.object({ label: z.string(), value: z.string() })).optional(),
  // What add-ons can do with the booking: GET /bookings/{id} only.
  addon_actions: z.array(AddonActionsSchema).optional(),
  date_cancelled_gmt: z.string().nullable().optional(),
  // passthrough: an embed this schema does not know yet is kept, not silently dropped (F45).
  _embedded: z.object({
    activity_log: z.array(ActivityLogEntrySchema).optional(),
    customer: z.array(EmbeddedCustomerSchema).optional(),
  }).passthrough().optional(),
  _links: z.record(z.unknown()).optional(),
}).passthrough();

export type BookingEntity = z.infer<typeof BookingEntitySchema>;
export type Reservation   = z.infer<typeof ReservationSchema>;
export type Payment       = z.infer<typeof PaymentEntitySchema>;
export type Refund        = z.infer<typeof RefundEntitySchema>;
export type CustomerSnapshot = z.infer<typeof CustomerSnapshotSchema>;
export type EmbeddedCustomer = z.infer<typeof EmbeddedCustomerSchema>;

// ─── Reservation entity / draft schemas ─

/**
 * Strict typed reservation schema for read/write contexts.
 * Extends the internal ReservationSchema with explicit nullable/optional
 * fields and stricter typing needed by the availability picker and inline editor.
 * Separate from the nested ReservationSchema used inside BookingEntitySchema so
 * we can export it without leaking the internal definition.
 */
export const ReservationEntitySchema = z.object({
  id:              z.number().int().positive(),
  booking_id:      z.number().int().positive(),
  service_id:      z.number().int().positive(),
  employee_id:     z.number().int().positive().nullable().optional(),
  location_id:     z.number().int().positive().nullable().optional(),
  // Resolved human-readable labels; null when unresolved.
  service_name:    z.string().nullable().optional(),
  employee_name:   z.string().nullable().optional(),
  location_name:   z.string().nullable().optional(),
  date:            z.string().regex(/^\d{4}-\d{2}-\d{2}$/),
  start_time:      z.string(),
  end_time:        z.string(),
  timezone:        z.string(),
  timezone_source: z.enum(['location', 'service', 'employee', 'site']).optional(),
  start_gmt:       z.string(),
  end_gmt:         z.string(),
  capacity:        z.number().int().positive().default(1),
  price:           z.string(),
  currency:        z.string().length(3),
});
export type ReservationEntity = z.infer<typeof ReservationEntitySchema>;

/**
 * Draft variant — server-computed fields (id, booking_id, start_gmt, end_gmt,
 * timezone, price, currency) are optional so the UI can submit a minimal shape
 * before the server fills in pricing and GMT timestamps.
 */
export const ReservationDraftSchema = ReservationEntitySchema
  .omit({ id: true, booking_id: true, start_gmt: true, end_gmt: true, timezone: true, price: true, currency: true })
  .extend({
    id:       z.number().int().positive().optional(),
    price:    z.string().optional(),
    currency: z.string().length(3).optional(),
  });
export type ReservationDraft = z.infer<typeof ReservationDraftSchema>;
