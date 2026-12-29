// src/Frontend/AdminApp/core/schemas/locations.schema.ts
import { __ } from '@core/i18n';
import { z } from 'zod';

// Native shape — what /minpin/v1/locations actually returns.
const EntitySchema = z.object({
  id: z.number(),
  name: z.string(),
  status: z.enum(['draft', 'published', 'trashed']),
  description: z.string().optional().default(''),
  address: z.string().nullable().optional(),
  city: z.string().nullable().optional(),
  country: z.string().nullable().optional(),
  postcode: z.string().nullable().optional(),
  timezone: z.string().nullable().optional(),
  phone: z.string().nullable().optional(),
  email: z.string().nullable().optional(),
  lat: z.number().nullable().optional(),
  lng: z.number().nullable().optional(),
  color: z.string().optional().default('#3858e9'),
  sort_order: z.number().optional().default(0),
  date_created: z.string().nullable().optional(),
  date_created_gmt: z.string().nullable().optional(),
  date_modified_gmt: z.string().nullable().optional(),
}).passthrough();

// API fields plus the names the forms use.
export const LocationEntitySchema = EntitySchema.transform(row => ({
  ...row,
  // The form needs strings.
  address: row.address ?? '',
  // Names the forms use
  status_enum: row.status,
  status_bool: row.status === 'published',
}));

export type LocationEntity = z.infer<typeof LocationEntitySchema>;

// The name list views use.
export type LocationResponse = LocationEntity;

// PRESERVE locationFormSchema and LOCATION_DEFAULTS verbatim — form consumers rely on exact shape.
export const locationFormSchema = z.object({
  name: z.string().min(1, __('Name is required', 'minpin')),
  description: z.string(),
  address: z.string(),
  status: z.boolean(),
  sort_order: z.number().int().min(0),
  color: z.string().regex(/^#(?:[0-9a-fA-F]{3}){1,2}$/, __('Invalid color', 'minpin')),
});

export type LocationFormData = z.infer<typeof locationFormSchema>;

// toRequestPayload: form shape → API payload. Accepts the boolean status of the form
// AND any direct API fields if caller passes them.
export function toRequestPayload(data: LocationFormData | Record<string, unknown>): Record<string, unknown> {
  const src = data as Record<string, unknown>;
  const out: Record<string, unknown> = {};

  if ('name' in src) out.name = src.name;
  if ('description' in src) out.description = src.description;
  if ('address' in src) out.address = src.address;
  if ('city' in src) out.city = src.city;
  if ('country' in src) out.country = src.country;
  if ('postcode' in src) out.postcode = src.postcode;
  if ('timezone' in src) out.timezone = src.timezone;
  if ('phone' in src) out.phone = src.phone;
  if ('email' in src) out.email = src.email;
  if ('lat' in src) out.lat = src.lat;
  if ('lng' in src) out.lng = src.lng;
  if ('color' in src) out.color = src.color;
  if ('sort_order' in src) out.sort_order = src.sort_order;

  // status: bool → API enum, or direct enum passthrough
  if ('status_enum' in src) out.status = src.status_enum;
  else if ('status' in src) {
    const s = src.status;
    out.status = typeof s === 'boolean' ? (s ? 'published' : 'draft') : s;
  }

  return out;
}

export const LOCATION_DEFAULTS: LocationFormData = {
  name: '',
  description: '',
  address: '',
  status: true,
  sort_order: 0,
  color: '#3858e9',
};
