// src/Frontend/AdminApp/web/features/bookings/bookingWriteErrorMessages.ts
//
// What the admin reads when the pipeline rejects a reservation (spec F44, D18), and on which row.
// Lunch and break are separate strings so translators can inflect each.
import { __, sprintf } from '@wordpress/i18n';
import { parseBookingWriteError, type BookingWriteError, type BreakInfo, type ReservationRefusal } from '@/features/bookings/bookingWriteErrors';

/** What ReservationBuilder shows on a visit. */
export type RowError = { code: string; message: string };

type ReservationError = Extract<BookingWriteError, { kind: 'reservation_unavailable' | 'reservation_in_break' }>;

function breakMessage(brk: BreakInfo | undefined): string {
  if (!brk) return __("This time falls into the employee's break.", 'minpin');
  return brk.type === 'lunch'
    ? sprintf(__("This time falls into the employee's lunch (%1$s–%2$s).", 'minpin'), brk.start, brk.end)
    : sprintf(__("This time falls into the employee's break (%1$s–%2$s).", 'minpin'), brk.start, brk.end);
}

function refusalMessage(reason: ReservationRefusal, brk: BreakInfo | undefined): string {
  if (reason === 'schedule_break') return breakMessage(brk);
  if (reason === 'employee_not_for_service') return __('The chosen employee does not do this service. Choose another employee or service.', 'minpin');
  if (reason === 'outside_hours') return __('The employee does not work at this time or at this location. Choose another time, or change the working hours first.', 'minpin');
  return __('This time is no longer available.', 'minpin');
}

/**
 * The row an error belongs to: its reservation_index (the position in the request's reservations,
 * M2a Task 10). When `rows` are known and the row at that index is not the error's saved
 * reservation while another row is, that other row.
 */
function rowFor(index: number, reservationId: number | undefined, rows?: ReadonlyArray<{ id?: number | null }>): number {
  if (!rows || reservationId === undefined || rows[index]?.id === reservationId) return index;
  const byId = rows.findIndex((row) => row.id === reservationId);
  return byId >= 0 ? byId : index;
}

/**
 * One message per rejected reservation, keyed by ROW index.
 * `rows` = the reservations the request sent (the detail view); the new-booking screen omits them.
 */
export function reservationRowErrors(
  error: ReservationError,
  rows?: ReadonlyArray<{ id?: number | null }>,
): Map<number, RowError> {
  const code = error.kind === 'reservation_in_break' ? 'minpin_reservation_in_break' : 'minpin_reservation_unavailable';
  const result = new Map<number, RowError>();
  for (const [key, reason] of Object.entries(error.byIndex)) {
    const index = Number(key);
    result.set(rowFor(index, error.ids[index], rows), {
      code,
      message: refusalMessage(reason, error.breaks[index]),
    });
  }
  return result;
}

/** One line of the several-breaks question: the reservation number (index + 1) and its break. */
function breakLine(index: number, brk: BreakInfo | undefined): string {
  if (!brk) return sprintf(__('Reservation %1$d: break', 'minpin'), index + 1);
  return brk.type === 'lunch'
    ? sprintf(__('Reservation %1$d: lunch %2$s–%3$s', 'minpin'), index + 1, brk.start, brk.end)
    : sprintf(__('Reservation %1$d: break %2$s–%3$s', 'minpin'), index + 1, brk.start, brk.end);
}

/**
 * Body of the "Book during a break?" dialog. confirm_break_overlap opens every break in the write,
 * so when more than one reservation is affected the question names each one on its own line
 * (D18: only with a warning). ConfirmDialog keeps the line breaks (.confirm-dialog__body is pre-line).
 */
export function breakConfirmMessage(error: Extract<BookingWriteError, { kind: 'reservation_in_break' }>): string {
  const indexes = [...new Set([...Object.keys(error.byIndex), ...Object.keys(error.breaks)].map(Number))]
    .sort((a, b) => a - b);
  if (indexes.length > 1) {
    return [
      __("These times fall into the employees' breaks:", 'minpin'),
      ...indexes.map((index) => `• ${breakLine(index, error.breaks[index])}`),
      __('Book anyway?', 'minpin'),
    ].join('\n');
  }
  const brk = indexes.length === 0 ? undefined : error.breaks[indexes[0]];
  if (!brk) return __("This time falls into the employee's break. Book anyway?", 'minpin');
  return brk.type === 'lunch'
    ? sprintf(__("This time falls into the employee's lunch (%1$s–%2$s). Book anyway?", 'minpin'), brk.start, brk.end)
    : sprintf(__("This time falls into the employee's break (%1$s–%2$s). Book anyway?", 'minpin'), brk.start, brk.end);
}

/** minpin_slot_busy: another request holds the employee's booking lock right now. */
export function slotBusyMessage(): string {
  return __('Someone is booking this time right now. Try again in a moment.', 'minpin');
}

/**
 * Notice text for a status change refused over its reservations — reviving a booking re-checks them
 * (D18): a break the admin may not override, a taken slot, or a busy lock. Null for any other error,
 * which the caller handles its own way. Several reservations are numbered (index + 1).
 */
export function statusChangeErrorMessage(error: unknown): string | null {
  const writeError = parseBookingWriteError(error);
  if (writeError.kind === 'slot_busy') return slotBusyMessage();
  if (writeError.kind === 'other') return null;
  const rows = [...reservationRowErrors(writeError).entries()].sort(([a], [b]) => a - b);
  if (rows.length === 1) return rows[0][1].message;
  if (rows.length > 1) {
    return rows
      .map(([row, { message }]) => sprintf(__('Reservation %1$d: %2$s', 'minpin'), row + 1, message))
      .join(' ');
  }
  const serverMessage = (error as { message?: unknown } | null)?.message;
  return typeof serverMessage === 'string' && serverMessage !== ''
    ? serverMessage
    : __('This time is no longer available.', 'minpin');
}
