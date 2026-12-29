// src/Frontend/AdminApp/core/schemas/employees.schema.ts
import { __ } from '@core/i18n';
import { z } from 'zod';

const KeyValuePairSchema = z.object({ key: z.string(), value: z.string() });

// Native shape — what /minpin/v1/employees actually returns.
const EntitySchema = z.object({
  id: z.number(),
  name: z.string(),
  status: z.enum(['draft', 'published', 'trashed']),
  email: z.string().nullable().optional(),
  phone: z.string().nullable().optional(),
  wp_user_id: z.number().nullable().optional(),
  timezone: z.string().nullable().optional(),
  color: z.string().nullable().optional(),
  bio: z.string().nullable().optional(),
  avatar_url: z.string().nullable().optional(),
  services: z.array(z.number()).optional().default([]),
  default_location_id: z.number().nullable().optional(),
  sort_order: z.number().optional().default(0),
  date_created: z.string().nullable().optional(),
  date_created_gmt: z.string().nullable().optional(),
  date_modified_gmt: z.string().nullable().optional(),
}).passthrough();

// API fields plus the names the forms use.
export const EmployeeEntitySchema = EntitySchema.transform(row => ({
  ...row,
  // The server leaves email and phone out entirely when the viewer may not read them (a
  // colleague's record, no contacts capability); an empty stored value arrives as null.
  has_email_phone: row.email !== undefined && row.phone !== undefined,
  // coerce nullable strings back to empty string for the form:
  email: row.email ?? '',
  phone: row.phone ?? '',
  bio: row.bio ?? '',
  color: row.color ?? '#3858e9',
  // names the forms use
  status_enum: row.status,
  status_bool: row.status === 'published',
  // Fields the API doesn't return — empty for the form:
  contacts: (row as Record<string, unknown>).contacts as Array<{key: string; value: string}> | undefined ?? [],
  social_networks: (row as Record<string, unknown>).social_networks as Array<{key: string; value: string}> | undefined ?? [],
  additional_info: (row as Record<string, unknown>).additional_info as Array<{key: string; value: string}> | undefined ?? [],
}));

export type EmployeeEntity = z.infer<typeof EmployeeEntitySchema>;
export type EmployeeResponse = EmployeeEntity;

// PRESERVE employeeFormSchema and EMPLOYEE_DEFAULTS verbatim — form consumers rely on exact shape.
export const employeeFormSchema = z.object({
  name: z.string().min(1, __('Name is required', 'minpin')),
  email: z.string().email().or(z.literal('')).optional(),
  phone: z.string(),
  bio: z.string(),
  avatar_url: z.string(),
  status: z.boolean(),
  sort_order: z.number().int().min(0),
  color: z.string().regex(/^#(?:[0-9a-fA-F]{3}){1,2}$/, __('Invalid color', 'minpin')),
  contacts: z.array(KeyValuePairSchema),
  social_networks: z.array(KeyValuePairSchema),
  additional_info: z.array(KeyValuePairSchema),
});

export type EmployeeFormData = z.infer<typeof employeeFormSchema>;

// toRequestPayload: form shape → API payload. Accepts the boolean status of the form
// AND any direct API fields if caller passes them.
export function toRequestPayload(data: EmployeeFormData | Record<string, unknown>): Record<string, unknown> {
  const src = data as Record<string, unknown>;
  const out: Record<string, unknown> = {};

  // "Duplicate": the server fills in everything else.
  if ('copy_from' in src) out.copy_from = src.copy_from;
  if ('name' in src) out.name = src.name;
  if ('bio' in src) out.bio = src.bio;
  if ('color' in src) out.color = src.color;
  if ('email' in src) out.email = src.email === '' ? null : src.email;
  if ('phone' in src) out.phone = src.phone === '' ? null : src.phone;
  // wp_user_id is never sent: the account link grants a booking scope and is written only
  // through POST/DELETE /employees/{id}/account. The server refuses the key with 400.
  if ('timezone' in src) out.timezone = src.timezone;
  if ('avatar_url' in src) out.avatar_url = src.avatar_url || null;
  if ('default_location_id' in src) out.default_location_id = src.default_location_id;
  if ('services' in src) out.services = src.services;

  // status: bool → API enum, or direct enum passthrough
  if ('status_enum' in src) out.status = src.status_enum;
  else if ('status' in src) {
    const s = src.status;
    out.status = typeof s === 'boolean' ? (s ? 'published' : 'draft') : s;
  }

  // Form fields the API does not store (the server drops them):
  if ('contacts' in src) out.contacts = src.contacts;
  if ('social_networks' in src) out.social_networks = src.social_networks;
  if ('additional_info' in src) out.additional_info = src.additional_info;
  if ('sort_order' in src) out.sort_order = src.sort_order;

  return out;
}

/**
 * What a scoped viewer may change on their own record — EmployeesController::SELF_EDITABLE.
 * Any other key in their PATCH is a 403.
 */
export const EMPLOYEE_SELF_EDITABLE_FIELDS = [
  'name', 'email', 'phone', 'bio', 'avatar_url', 'timezone', 'color',
  'contacts', 'social_networks', 'additional_info',
] as const;

/**
 * Fields the server returns only to a holder of minpin_read_employee_contacts
 * (EmployeesSerializer `required_cap`). Email and phone also reach the employee on their own
 * record (EmployeesController::OWN_READABLE). For a viewer who did not receive a field the form
 * holds an empty value: sending it would wipe the stored one — the key is left out instead.
 */
export const EMPLOYEE_EMAIL_PHONE_FIELDS = ['email', 'phone'] as const;
export const EMPLOYEE_CONTACT_LIST_FIELDS = ['contacts', 'social_networks', 'additional_info'] as const;

export interface EmployeeWriteAccess {
  /** A restricted booking scope (useIsScopedViewer): own record, personal fields only. */
  scoped: boolean;
  /** Holds minpin_read_employee_contacts. */
  canReadContacts: boolean;
  /** The server sent this record's email and phone (`has_email_phone`). */
  hasEmailPhone?: boolean;
}

/** The form data narrowed to the keys this viewer may send and has actually read. */
export function restrictEmployeeFormData(
  data: EmployeeFormData | Record<string, unknown>,
  access: EmployeeWriteAccess,
): Record<string, unknown> {
  const canWriteEmailPhone = access.canReadContacts || Boolean(access.hasEmailPhone);
  const out: Record<string, unknown> = {};
  for (const [key, value] of Object.entries(data)) {
    if (!canWriteEmailPhone && (EMPLOYEE_EMAIL_PHONE_FIELDS as readonly string[]).includes(key)) continue;
    if (!access.canReadContacts && (EMPLOYEE_CONTACT_LIST_FIELDS as readonly string[]).includes(key)) continue;
    if (access.scoped && !(EMPLOYEE_SELF_EDITABLE_FIELDS as readonly string[]).includes(key)) continue;
    out[key] = value;
  }
  return out;
}

export const EMPLOYEE_DEFAULTS: EmployeeFormData = {
  name: '',
  email: '',
  phone: '',
  bio: '',
  avatar_url: '',
  status: true,
  sort_order: 0,
  color: '#3858e9',
  contacts: [],
  social_networks: [],
  additional_info: [],
};
