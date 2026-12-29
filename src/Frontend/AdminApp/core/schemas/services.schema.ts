// src/Frontend/AdminApp/core/schemas/services.schema.ts
import { __ } from '@core/i18n';
import { z } from 'zod';
import { isEmptyTerms, termsErrors } from '@core/catalog/terms';

/** What one employee has different from the service, see EmployeeOverrides.php. */
const OwnTermsSchema = z.object({
  employee_id: z.number(),
  price: z.string().nullable(),
  duration_minutes: z.number().nullable(),
  min_capacity: z.number().nullable(),
  max_capacity: z.number().nullable(),
});

const DepositTypeEnum = z.enum(['disabled', 'fixed', 'percentage']);

// Native shape (as returned by /minpin/v1/services)
const EntitySchema = z.object({
  id: z.number(),
  name: z.string(),
  status: z.enum(['draft', 'published', 'trashed']),
  description: z.string().optional(),
  image_url: z.string().nullable().optional(),
  type: z.enum(['on_premise', 'online']).optional(),
  duration_minutes: z.number(),
  buffer_before_minutes: z.number(),
  buffer_after_minutes: z.number(),
  capacity_mode: z.enum(['private', 'group']),
  min_capacity: z.number(),
  max_capacity: z.number(),
  multiply_price: z.boolean(),
  quantity_label: z.string(),
  price: z.string(),
  cost_basis: z.string().nullable().optional(),
  default_timezone: z.string().nullable().optional(),
  default_employee_id: z.number().nullable().optional(),
  default_location_id: z.number().nullable().optional(),
  category_id: z.number().nullable().optional(),
  employees: z.array(z.number()).optional().default([]),
  employee_overrides: z.array(OwnTermsSchema).optional().default([]),
  locations: z.array(z.number()).optional().default([]),
  // Only in the edit context; the rest of the catalogue is read by the public form too.
  color: z.string().optional().default(''),
  sort_order: z.number().optional().default(0),
  deposit_type: DepositTypeEnum.optional().default('disabled'),
  deposit_amount: z.string().optional().default('0.00'),
  min_booking_advance: z.number().nullable().optional().default(null),
  max_booking_advance: z.number().nullable().optional().default(null),
  time_step_override: z.number().optional().default(0),
  notification_notice_1: z.string().optional().default(''),
  notification_notice_2: z.string().optional().default(''),
  date_created: z.string().nullable().optional(),
  date_created_gmt: z.string().nullable().optional(),
  date_modified_gmt: z.string().nullable().optional(),
}).passthrough();

// Blended shape — API fields plus the names the forms use.
export const ServiceEntitySchema = EntitySchema.transform((row) => {
  return {
    ...row,
    // Duration and buffers
    duration: row.duration_minutes,
    buffer_before: row.buffer_before_minutes,
    buffer_after: row.buffer_after_minutes,
    // Group service
    is_group_service: row.capacity_mode === 'group',
    // Status aliases: keep API enum as status_enum, expose bool as status_bool,
    // and also keep original `status` as the string (callers that used
    // `status: boolean` must switch to status_bool; the form does so below).
    status_enum: row.status as 'draft' | 'published' | 'trashed',
    status_bool: row.status === 'published',
  };
});

export type ServiceEntity = z.infer<typeof ServiceEntitySchema>;

// The name list views use.
export type ServiceResponse = ServiceEntity;

// ── Form schema (preserved verbatim — consumers rely on exact field names) ───

export const serviceFormSchema = z.object({
  name: z.string().min(1, __('Name is required', 'minpin')),
  description: z.string(),
  image_url: z.string(),
  price: z.string(),
  duration: z.number().int().min(1, __('Duration must be at least 1 minute', 'minpin')),
  color: z.string().regex(/^#(?:[0-9a-fA-F]{3}){1,2}$/, __('Invalid color', 'minpin')),
  status: z.boolean(),
  category_id: z.number().nullable(),
  /** Who does it. */
  employees: z.array(z.number()),
  employee_overrides: z.array(OwnTermsSchema),
  sort_order: z.number().int().min(0),
  // Scheduling
  buffer_before: z.number().int().min(0),
  buffer_after: z.number().int().min(0),
  min_booking_advance: z.number().int().min(0).nullable(),
  max_booking_advance: z.number().int().min(1, __('At least 1 minute, or empty for no limit', 'minpin')).nullable(),
  time_step_override: z.number().int().min(0).max(1440, __('At most 1440 minutes', 'minpin')),
  // Capacity
  is_group_service: z.boolean(),
  min_capacity: z.number().int().min(1),
  max_capacity: z.number().int().min(1),
  multiply_price: z.boolean(),
  quantity_label: z.string().max(100, __('At most 100 characters', 'minpin')),
  // Deposit
  deposit_type: DepositTypeEnum,
  deposit_amount: z.string(),
  // Notifications
  notification_notice_1: z.string(),
  notification_notice_2: z.string(),
}).superRefine((d, ctx) => {
  // The rules of ServiceFields.php, told before the save. Fields that are hidden are not checked.
  const refuse = (path: string, message: string) => ctx.addIssue({ code: z.ZodIssueCode.custom, path: [path], message });
  if (d.max_booking_advance !== null && (d.min_booking_advance ?? 0) > d.max_booking_advance) {
    refuse('max_booking_advance', __('Must not be shorter than “Book at least”: nobody could book', 'minpin'));
  }
  if (d.deposit_type !== 'disabled') {
    if (!/^\d{1,8}(\.\d{1,2})?$/.test(d.deposit_amount)) refuse('deposit_amount', __('Enter a number, for example 12.50', 'minpin'));
    else if (Number(d.deposit_amount) === 0) refuse('deposit_amount', __('Enter more than 0, or choose “No deposit”', 'minpin'));
    else if (d.deposit_type === 'percentage' && Number(d.deposit_amount) > 100) refuse('deposit_amount', __('At most 100%', 'minpin'));
  }
  if (d.is_group_service && d.min_capacity > d.max_capacity) {
    refuse('max_capacity', __('Must not be less than “Fewest people”', 'minpin'));
  }
  if (d.employee_overrides.some((o) => d.employees.includes(o.employee_id) && Object.keys(termsErrors(o, d)).length > 0)) {
    refuse('employee_overrides', __('Check the own price or time', 'minpin'));
  }
});

export type ServiceFormData = z.infer<typeof serviceFormSchema>;

// ── toRequestPayload: maps form shape (or mixed shape) to API payload ──

export function toRequestPayload(data: ServiceFormData | Record<string, unknown>): Record<string, unknown> {
  const out: Record<string, unknown> = {};
  const d = data as Record<string, unknown>;

  // Core fields
  if ('name' in d) out.name = d.name;
  if ('description' in d) out.description = d.description;
  if ('image_url' in d) out.image_url = d.image_url || null;
  if ('price' in d) out.price = d.price;
  if ('cost_basis' in d) out.cost_basis = d.cost_basis;

  // Duration: `duration` → API `duration_minutes`
  if ('duration_minutes' in d) out.duration_minutes = d.duration_minutes;
  else if ('duration' in d) out.duration_minutes = d.duration;

  // Buffers
  if ('buffer_before_minutes' in d) out.buffer_before_minutes = d.buffer_before_minutes;
  else if ('buffer_before' in d) out.buffer_before_minutes = d.buffer_before;

  if ('buffer_after_minutes' in d) out.buffer_after_minutes = d.buffer_after_minutes;
  else if ('buffer_after' in d) out.buffer_after_minutes = d.buffer_after;

  // Status: boolean → API enum, OR enum passthrough
  if ('status_enum' in d) {
    out.status = d.status_enum;
  } else if ('status' in d) {
    const s = d.status;
    out.status = typeof s === 'boolean' ? (s ? 'published' : 'draft') : s;
  }

  // Capacity mode: bool → API enum
  if ('capacity_mode' in d) out.capacity_mode = d.capacity_mode;
  else if ('is_group_service' in d) out.capacity_mode = d.is_group_service ? 'group' : 'private';

  // Direct passthrough for other API fields
  for (const key of [
    'type', 'min_capacity', 'max_capacity', 'multiply_price', 'quantity_label',
    'default_timezone', 'default_employee_id', 'default_location_id',
    'category_id', 'employees', 'locations',
  ]) {
    if (key in d) out[key] = d[key];
  }

  // Same names on the server, see ServiceFields.php
  for (const key of [
    'color', 'sort_order', 'min_booking_advance', 'max_booking_advance',
    'time_step_override', 'deposit_amount', 'deposit_type',
    'notification_notice_1', 'notification_notice_2',
  ]) {
    if (key in d) out[key] = d[key];
  }

  // The form hides these; a stored value stays.
  if (d.deposit_type === 'disabled') delete out.deposit_amount;
  if (d.is_group_service === false) {
    for (const key of ['min_capacity', 'max_capacity', 'multiply_price', 'quantity_label']) delete out[key];
  }

  if (Array.isArray(d.employee_overrides)) {
    const people = d.employees as number[] | undefined;
    out.employee_overrides = (d.employee_overrides as z.infer<typeof OwnTermsSchema>[])
      .filter((o) => !people || people.includes(o.employee_id))
      .map((o) => ({ ...o, price: o.price || null, ...(d.is_group_service === false ? { min_capacity: null, max_capacity: null } : {}) }))
      .filter((o) => !isEmptyTerms(o));
  }

  return out;
}

export const SERVICE_DEFAULTS: ServiceFormData = {
  name: '',
  description: '',
  image_url: '',
  price: '0',
  duration: 30,
  color: '#1788FB',
  status: true,
  category_id: null,
  employees: [],
  employee_overrides: [],
  sort_order: 0,
  buffer_before: 0,
  buffer_after: 0,
  min_booking_advance: null,
  max_booking_advance: null,
  time_step_override: 0,
  is_group_service: false,
  min_capacity: 1,
  max_capacity: 1,
  multiply_price: false,
  quantity_label: '',
  deposit_type: 'disabled',
  deposit_amount: '0',
  notification_notice_1: '',
  notification_notice_2: '',
};
