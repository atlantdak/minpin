// src/Frontend/AdminApp/core/schemas/activity.schema.ts
//
// Canonical shape of GET/POST minpin/v1/admin/activity(/read) — the
// bell's feed. Mirrors the backend contract exactly:
// `customer_name`/`service_name`/`start_gmt` are nullable — the join has
// nothing to show for a guest booking, a booking with no reservation yet,
// etc. — and the bell must render that gracefully rather than assume a name.
import { z } from 'zod';

export const ActivityTypeEnum = z.enum(['booking_new', 'booking_cancelled', 'booking_paid']);
export type ActivityType = z.infer<typeof ActivityTypeEnum>;

export const ActivityItemSchema = z.object({
  key: z.string(),
  type: ActivityTypeEnum,
  booking_id: z.number(),
  occurred_at_gmt: z.string(),
  read: z.boolean(),
  customer_name: z.string().nullable(),
  service_name: z.string().nullable(),
  start_gmt: z.string().nullable(),
});
export type ActivityItem = z.infer<typeof ActivityItemSchema>;

export const ActivityFeedSchema = z.object({
  unread_count: z.number(),
  types: z.object({
    booking_new: z.boolean(),
    booking_cancelled: z.boolean(),
    // Absent for a viewer without minpin_read_payments.
    booking_paid: z.boolean().optional(),
  }),
  items: z.array(ActivityItemSchema),
});
export type ActivityFeed = z.infer<typeof ActivityFeedSchema>;

/** POST /admin/activity/read body — exactly one of the three shapes. */
export type MarkActivityReadRequest =
  | { all: true }
  | { keys: string[] }
  | { booking_ids: number[] };

/**
 * GET /admin/activity/history — the full-history page (LinkedIn-style):
 * every activity event, read ones included, newest first, plain pagination.
 * Item shape is identical to the bell's ActivityItemSchema.
 */
export const ActivityHistorySchema = z.object({
  items: z.array(ActivityItemSchema),
  page: z.number(),
  per_page: z.number(),
  total: z.number(),
  total_pages: z.number(),
});
export type ActivityHistory = z.infer<typeof ActivityHistorySchema>;
