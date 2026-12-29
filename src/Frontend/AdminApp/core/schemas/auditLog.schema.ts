// GET minpin/v1/admin/audit-log and /filters (AuditLogController.php).
import { z } from 'zod';

const ValueSchema = z.union([z.string(), z.number(), z.boolean(), z.null()]);

export const AuditChangeSchema = z.object({
  field: z.string(),
  // Absent when only the name of the changed field is kept.
  from: ValueSchema.optional(),
  to: ValueSchema.optional(),
});
export type AuditChange = z.infer<typeof AuditChangeSchema>;

export const AuditLogItemSchema = z.object({
  id: z.number(),
  created_at_gmt: z.string(),
  actor: z.object({ type: z.string(), id: z.number().nullable(), name: z.string() }),
  entity: z.object({
    type: z.string(),
    id: z.number(),
    label: z.string().nullable(),
    booking_id: z.number().nullable(),
  }),
  action: z.string(),
  attempt: z.string().nullable(),
  changes: z.array(AuditChangeSchema),
  description: z.string().nullable(),
  ip: z.string().nullable(),
});
export type AuditLogItem = z.infer<typeof AuditLogItemSchema>;

export const AuditLogPageSchema = z.object({
  items: z.array(AuditLogItemSchema),
  page: z.number(),
  per_page: z.number(),
  total: z.number(),
  total_pages: z.number(),
});
export type AuditLogPageData = z.infer<typeof AuditLogPageSchema>;

export const AuditLogChoicesSchema = z.object({
  authors: z.array(z.object({ id: z.number(), name: z.string() })),
  entity_types: z.array(z.string()),
  actions: z.array(z.string()),
});
export type AuditLogChoices = z.infer<typeof AuditLogChoicesSchema>;

export interface AuditLogFilters {
  /** A WordPress user id, "customer" or "system". */
  author?: string;
  entity_type?: string;
  action?: string;
  /** Whole days in the site's time zone, both included. */
  from?: string;
  to?: string;
}
