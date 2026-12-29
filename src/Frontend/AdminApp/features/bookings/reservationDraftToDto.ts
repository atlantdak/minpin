// features/bookings/reservationDraftToDto.ts
//
// Maps a ReservationDraft (frontend shape) to the reservation DTO of POST /bookings
// (BookingWritePipeline toCreate):
//   { service_id, employee_id, location_id, start_gmt, end_gmt, capacity }
//
// A row gets its instants one of two ways:
//   - AvailabilityPicker: the slot's own start_gmt/end_gmt are set on the row and sent as they are.
//   - Manual time: VisitTime clears start_gmt/end_gmt whenever a date, a time or the row's time
//     zone changes, so only the wall-clock date + start_time (+ end_time) remain. They are converted
//     here — for POST (reservationDraftToDto) and for the detail view's PUT (withReservationGmt) — in
//     the row's time zone: its own `timezone` when set (a stored reservation shows its times in
//     it; the timezone chip changes it), else the site zone (boot payload env.timezone). Without that
//     the pipeline answers 400 on create and keeps the old start on update (spec F52).

import type { ReservationDraft } from '@core/schemas/booking.schema';
import { siteWallTimeToUtcIso } from '@core/time/siteTime';

/** The fields the time conversion reads; ReservationDraft and ReservationEntity both fit. */
type TimedRow = { date?: string; start_time?: string; end_time?: string; timezone?: string };

/**
 * The row's time zone — the zone its wall times are shown, typed and converted in: its own
 * `timezone` when it is a non-empty string Intl accepts, else the site zone when Intl accepts it,
 * else "UTC". The result feeds render-time Intl calls (AvailabilityPicker, VisitTime), so a zone
 * Intl rejects never comes out of here.
 */
export function reservationTimeZone(row: TimedRow, siteTimeZone: string): string {
  if (typeof row.timezone === 'string' && row.timezone !== '' && isSupportedTimeZone(row.timezone)) {
    return row.timezone;
  }
  return isSupportedTimeZone(siteTimeZone) ? siteTimeZone : 'UTC';
}

/** Whether Intl.DateTimeFormat accepts `zone` (an IANA name, "UTC" or a bare offset such as "+05:30"). */
function isSupportedTimeZone(zone: string): boolean {
  try {
    new Intl.DateTimeFormat('en-US', { timeZone: zone });
    return true;
  } catch {
    return false;
  }
}

export interface ReservationDto {
  service_id: number;
  employee_id: number | null;
  location_id: number | null;
  start_gmt: string | null;
  end_gmt: string | null;
  capacity: number;
}

/**
 * Convert a ReservationDraft to the wire DTO for POST /bookings.
 *
 * - service_id, employee_id, location_id, capacity: direct passthrough.
 * - start_gmt / end_gmt: the picked slot's values when the draft carries a start_gmt;
 *   otherwise date + start_time / end_time converted in the row's time zone (the draft's own
 *   `timezone`, or `siteTimeZone` when it has none); null when the draft has no date or no
 *   start time (the server rejects that write).
 *
 * @throws RangeError when a manual time does not exist in the row's time zone (spring-forward gap).
 */
export function reservationDraftToDto(draft: ReservationDraft, siteTimeZone: string): ReservationDto {
  const picked = pickedSlotGmt(draft);
  const zone = reservationTimeZone(draft, siteTimeZone);
  return {
    service_id:  draft.service_id,
    employee_id: draft.employee_id ?? null,
    location_id: draft.location_id ?? null,
    start_gmt:   picked ? picked.start : manualGmt(draft.date, draft.start_time, zone),
    end_gmt:     picked ? picked.end : manualGmt(draft.date, draft.end_time, zone),
    capacity:    draft.capacity ?? 1,
  };
}

/**
 * The detail view's PUT row: returned as it is when it still carries a start_gmt (untouched or
 * picked) or has no date/start time; otherwise a copy whose start_gmt (and end_gmt, when an end
 * time exists) is converted in the row's time zone (`reservationTimeZone(row, siteTimeZone)`).
 *
 * @throws RangeError when a typed time does not exist in that zone.
 */
export function withReservationGmt<T extends TimedRow>(row: T, siteTimeZone: string): T {
  if (pickedSlotGmt(row) !== null) return row;
  const zone = reservationTimeZone(row, siteTimeZone);
  const start = manualGmt(row.date, row.start_time, zone);
  if (start === null) return row;
  return { ...row, start_gmt: start, end_gmt: manualGmt(row.date, row.end_time, zone) ?? undefined };
}

/** start_gmt / end_gmt set by AvailabilityPicker or the server — not part of TimedRow, hence the `in` checks. */
function pickedSlotGmt(row: TimedRow): { start: string; end: string | null } | null {
  const start = 'start_gmt' in row && typeof row.start_gmt === 'string' && row.start_gmt !== ''
    ? row.start_gmt
    : null;
  if (start === null) return null;
  const end = 'end_gmt' in row && typeof row.end_gmt === 'string' && row.end_gmt !== ''
    ? row.end_gmt
    : null;
  return { start, end };
}

function manualGmt(date: string | undefined, time: string | undefined, timeZone: string): string | null {
  return date && time ? siteWallTimeToUtcIso(date, time, timeZone) : null;
}
