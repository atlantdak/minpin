// src/Frontend/AdminApp/features/bookings/bookingWriteErrors.ts
//
// The reservation errors BookingWritePipeline really sends (spec F44, D18; M2a Tasks 6 and 10):
//   400 minpin_reservation_unavailable  data.errors[] = {reservation_index, reservation_id?, reason: 'slot_conflict' | 'outside_hours' | 'schedule_break', break?}
//   400 minpin_reservation_in_break     data.errors[] = {reservation_index, reservation_id?, reason: 'schedule_break', break: {type, start, end}},
//                                      data.can_override = the current user holds minpin_book_during_breaks
//   400 minpin_employee_not_for_service data.errors[], at least one with reason 'employee_not_for_service'
//   409 minpin_slot_busy                data.retry_after = seconds (ErrorFactory::slotBusy)
// reservation_index is the position in the request's `reservations`; reservation_id names a saved one.
// Both booking screens used to wait for an obsolete slot-unavailable code, which the server never sends.
// Texts shown to the admin live in web/features/bookings/bookingWriteErrorMessages.ts.

/** A schedule break in site-local wall time ("HH:MM"), as the error payload names it. */
export interface BreakInfo {
  type: 'break' | 'lunch';
  start: string;
  end: string;
}

export type ReservationRefusal = 'slot_conflict' | 'outside_hours' | 'schedule_break' | 'employee_not_for_service';

const KNOWN_REFUSALS: readonly unknown[] = ['outside_hours', 'schedule_break', 'employee_not_for_service'];

export type BookingWriteError =
  | {
      kind: 'reservation_unavailable';
      byIndex: Record<number, ReservationRefusal>;
      breaks: Record<number, BreakInfo>;
      /** reservation_index → reservation_id, for entries about a saved reservation. */
      ids: Record<number, number>;
    }
  | {
      kind: 'reservation_in_break';
      byIndex: Record<number, 'schedule_break'>;
      breaks: Record<number, BreakInfo>;
      ids: Record<number, number>;
      canOverride: boolean;
    }
  | { kind: 'slot_busy'; retryAfterSeconds: number }
  | { kind: 'other'; message: string };

/** What ErrorFactory::slotBusy() sends today; used when retry_after is missing. */
const DEFAULT_RETRY_AFTER_SECONDS = 2;

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null;
}

function readBreak(value: unknown): BreakInfo | null {
  if (!isRecord(value)) return null;
  const { type, start, end } = value;
  if ((type !== 'break' && type !== 'lunch') || typeof start !== 'string' || typeof end !== 'string') {
    return null;
  }
  return { type, start, end };
}

/**
 * Classify an error thrown by a booking create/update mutation.
 * Accepts an ApiError or any `{ code, message, data }`-shaped value; never throws.
 * Entries without a numeric reservation_index are skipped.
 */
export function parseBookingWriteError(error: unknown): BookingWriteError {
  const source = isRecord(error) ? error : {};
  const code = typeof source.code === 'string' ? source.code : '';
  const message = typeof source.message === 'string' ? source.message : '';
  const data = isRecord(source.data) ? source.data : {};

  if (code === 'minpin_slot_busy') {
    const retryAfter = Number(data.retry_after);
    return {
      kind: 'slot_busy',
      retryAfterSeconds: Number.isFinite(retryAfter) && retryAfter > 0 ? retryAfter : DEFAULT_RETRY_AFTER_SECONDS,
    };
  }

  if (!['minpin_reservation_unavailable', 'minpin_reservation_in_break', 'minpin_employee_not_for_service'].includes(code)) {
    return { kind: 'other', message };
  }

  const byIndex: Record<number, ReservationRefusal> = {};
  const breaks: Record<number, BreakInfo> = {};
  const ids: Record<number, number> = {};
  for (const entry of Array.isArray(data.errors) ? data.errors : []) {
    if (!isRecord(entry) || typeof entry.reservation_index !== 'number') continue;
    const index = entry.reservation_index;
    byIndex[index] = KNOWN_REFUSALS.includes(entry.reason) ? (entry.reason as ReservationRefusal) : 'slot_conflict';
    const brk = readBreak(entry.break);
    if (brk) breaks[index] = brk;
    if (typeof entry.reservation_id === 'number') ids[index] = entry.reservation_id;
  }

  if (code === 'minpin_reservation_in_break') {
    const inBreak: Record<number, 'schedule_break'> = {};
    for (const index of Object.keys(byIndex)) inBreak[Number(index)] = 'schedule_break';
    return { kind: 'reservation_in_break', byIndex: inBreak, breaks, ids, canOverride: data.can_override === true };
  }

  return { kind: 'reservation_unavailable', byIndex, breaks, ids };
}
