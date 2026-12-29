// availability-queries.ts — API availability hook for admin booking forms.
//
// Consumes GET /minpin/v1/availability (AvailabilityController, M7).
//
// Flat slot shape per spec §6:
//   { service_id, employee_id?, location_id?, timezone, timezone_source,
//     slots: [{ start_gmt, end_gmt, employee_id, location_id, seats_available }] }
//
// Usage:
//   const { data } = useAvailability({ service_id: 5, from: '2026-06-01', to: '2026-06-30' });
//   data?.slots.forEach(slot => ...)
//
// The public form has a store of its own: AppointmentForm/hooks/useAvailability.js.

import { useQuery } from '@tanstack/react-query';
import { useRestClient } from '@web/providers/RestClientProvider';

const AVAILABILITY_KEY = 'availability';
const AVAILABILITY_PATH = '/availability';

// ---------------------------------------------------------------------------
// Types
// ---------------------------------------------------------------------------

export interface AvailabilitySlot {
  start_gmt: string;        // ISO-8601 UTC, e.g. "2026-06-10T07:00:00Z"
  end_gmt: string;          // ISO-8601 UTC
  employee_id: number;
  location_id: number | null;
  seats_available: number;
}

export interface AvailabilityResult {
  service_id: number;
  employee_id?: number;     // Present only when employee_id filter was passed
  location_id?: number;     // Present only when location_id filter was passed
  timezone: string;         // IANA identifier
  timezone_source: string;  // location | service | employee | override
  slots: AvailabilitySlot[];
}

export interface AvailabilityParams {
  service_id: number;
  from?: string;            // Y-m-d — defaults to today server-side
  to?: string;              // Y-m-d — defaults to from+30d server-side; at most 92 days
  /** Single-day shorthand — covers that one day; `to` is sent as the next calendar day (endpoint's `to` is exclusive). */
  date?: string;
  employee_id?: number;
  location_id?: number;
  capacity?: number;
  /** The booking being changed: its own time counts as free. */
  exclude_booking_id?: number;
  timezone?: string;        // IANA identifier for output conversion
}

// ---------------------------------------------------------------------------
// useAvailability — fetch flat slot list from API
// ---------------------------------------------------------------------------

/**
 * nextDay — returns the calendar day after `ymd` (Y-m-d), formatted Y-m-d.
 *
 * Uses Date.UTC + getUTC* so the arithmetic is independent of the browser's
 * local time zone (a plain `new Date(ymd)` + local getters would roll over
 * at the wrong instant for negative-UTC-offset zones).
 */
function nextDay(ymd: string): string {
  const [year, month, day] = ymd.split('-').map(Number);
  const d = new Date(Date.UTC(year, month - 1, day + 1));
  const y  = String(d.getUTCFullYear()).padStart(4, '0');
  const m  = String(d.getUTCMonth() + 1).padStart(2, '0');
  const dd = String(d.getUTCDate()).padStart(2, '0');
  return `${y}-${m}-${dd}`;
}

export function buildAvailabilityQuery(params: AvailabilityParams): string {
  // `date` is a single-day shorthand; `from`/`to` take precedence when provided.
  // The endpoint's `to` is exclusive, so the shorthand's `to` is the day after `date`.
  const from = params.from ?? params.date;
  const to   = params.to   ?? (params.date ? nextDay(params.date) : undefined);

  const parts: string[] = [`service_id=${encodeURIComponent(params.service_id)}`];
  // Staff may record a visit that has already started today; the server honours this only for them.
  parts.push('include_past_hours=1');
  if (from) {
    parts.push(`from=${encodeURIComponent(from)}`);
  }
  if (to) {
    parts.push(`to=${encodeURIComponent(to)}`);
  }
  if (params.employee_id) {
    parts.push(`employee_id=${encodeURIComponent(params.employee_id)}`);
  }
  if (params.location_id) {
    parts.push(`location_id=${encodeURIComponent(params.location_id)}`);
  }
  if (params.capacity) {
    parts.push(`capacity=${encodeURIComponent(params.capacity)}`);
  }
  if (params.exclude_booking_id) {
    parts.push(`exclude_booking_id=${encodeURIComponent(params.exclude_booking_id)}`);
  }
  if (params.timezone) {
    parts.push(`timezone=${encodeURIComponent(params.timezone)}`);
  }
  return '?' + parts.join('&');
}

/**
 * useAvailability — admin SPA hook for fetching available slots from API.
 *
 * Disabled when service_id is 0 or undefined.
 * Caches by [AVAILABILITY_KEY, params] so refetching on param change is automatic.
 *
 * @param params AvailabilityParams — service_id required; from/to/employee_id/location_id optional.
 */
export function useAvailability(params: AvailabilityParams) {
  const client = useRestClient();
  // When `date` is the single-day shorthand, also require it to be non-empty.
  const dateOk = params.date === undefined || params.date.length > 0;
  const enabled = params.service_id > 0 && dateOk;

  return useQuery({
    queryKey: [AVAILABILITY_KEY, params],
    queryFn: () =>
      client.get<AvailabilityResult>(
        AVAILABILITY_PATH + buildAvailabilityQuery(params),
      ),
    enabled,
    staleTime: 60_000,  // 1 min — availability changes with new bookings
  });
}
