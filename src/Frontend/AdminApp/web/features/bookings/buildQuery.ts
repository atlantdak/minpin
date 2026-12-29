import type { BookingFilterParams } from './descriptor';

/**
 * Serializes BookingFilterParams to a URL query string per spec §4.3.
 *
 * Rules:
 * - undefined / null values are omitted.
 * - `status` as string[] → repeated `status[]=xyz` params.
 * - `status` as string → single `status=xyz` (URLSearchParams form).
 * - `payment_status` as string[] → repeated `payment_status[]=xyz` params.
 * - `payment_status` as string → single `payment_status=xyz` (URLSearchParams form).
 * - `origin` → the same two forms.
 * - Other values → stringified via String(value).
 *
 * The returned string is NOT URL-prefixed (no leading '?'); callers prepend as needed.
 */
export function buildBookingQueryString(params: BookingFilterParams): string {
  const p = new URLSearchParams();
  for (const [key, value] of Object.entries(params)) {
    if (value === undefined || value === null) continue;
    if ((key === 'status' || key === 'payment_status' || key === 'origin') && Array.isArray(value)) {
      for (const s of value as string[]) {
        p.append(`${key}[]`, s);
      }
    } else {
      p.set(key, String(value));
    }
  }
  return p.toString();
}
