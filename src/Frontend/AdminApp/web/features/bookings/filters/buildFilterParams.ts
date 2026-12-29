/**
 * buildFilterParams.ts — M1.1
 *
 * Provides parseBookingFilterParams(URLSearchParams): BookingFilterParams
 * using per-field validation from BookingsListParamsSchema.
 *
 * This is the single entry point for turning raw URL strings into typed filter params.
 * The companion BookingsListPage does similar per-field parsing directly on a
 * Record<string,string>; this utility wraps that for the URLSearchParams form
 * (used by tests and future consumers that read window.location.search directly).
 *
 * Backend-verified param names (decisions §6):
 *   search, employee_id, service_id, location_id,
 *   payment_status (scalar or list — Task 4),
 *   min_total, max_total (decimal strings), slot_from, slot_to,
 *   orderby ∈ {id, date_created_gmt, status, total}, order ∈ {asc, desc}.
 */
import { BookingsListParamsSchema, type BookingFilterParams } from '../descriptor';

type SchemaShape = Record<
  string,
  { safeParse: (v: unknown) => { success: boolean; data?: unknown } }
>;

/**
 * Parses URLSearchParams into BookingFilterParams with per-field validation.
 * Invalid individual fields are silently dropped; valid ones are preserved.
 *
 * Handles:
 *  - Repeated `status[]` / `payment_status[]` keys → coerced to string[]
 *  - `paged` → aliased to `page` before parse
 *  - Comma-separated status / payment_status string → split to array
 */
export function parseBookingFilterParams(searchParams: URLSearchParams): BookingFilterParams {
  // Build a Record<string, unknown> from URLSearchParams, handling repeated keys.
  const raw: Record<string, unknown> = {};
  for (const [key, value] of searchParams.entries()) {
    if (key === 'status[]' || key === 'payment_status[]' || key === 'origin[]') {
      // Collect all status[] / payment_status[] values into an array
      const field = key.slice(0, -2);
      const existing = raw[field];
      if (Array.isArray(existing)) {
        existing.push(value);
      } else {
        raw[field] = [value];
      }
    } else {
      raw[key] = value;
    }
  }

  // Alias paged → page (WP reserves `page` in URL; SPA uses `paged`)
  if (raw.paged !== undefined) {
    raw.page = raw.paged;
    delete raw.paged;
  }

  // Handle comma-separated status / payment_status string
  for (const field of ['status', 'payment_status', 'origin'] as const) {
    const rawValue = raw[field];
    if (typeof rawValue === 'string' && rawValue.includes(',')) {
      raw[field] = rawValue.split(',').map((s) => s.trim()).filter(Boolean);
    }
  }

  // Per-field parse using Zod schema shape
  const shape = BookingsListParamsSchema.shape as SchemaShape;
  const parsed: Record<string, unknown> = {};

  for (const [key, fieldSchema] of Object.entries(shape)) {
    const value = raw[key];
    if (value === undefined) continue;
    const result = fieldSchema.safeParse(value);
    if (result.success) {
      parsed[key] = result.data;
    }
  }

  return parsed as BookingFilterParams;
}
