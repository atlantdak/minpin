// The words for where a booking came from and why it was cancelled. The codes are those of
// BookingOrigin.php and CancelReason.php.
import { __, sprintf } from '@wordpress/i18n';
import type { BookingCancellation, BookingOriginFilter } from '@core/schemas/booking.schema';

export const ORIGIN_LABELS: Record<BookingOriginFilter, string> = {
  form: __('Booking form', 'minpin'),
  staff: __('Added by staff', 'minpin'),
  api: __('API', 'minpin'),
  unknown: __('Not recorded', 'minpin'),
};

/** A code this version does not know yet reads as unknown. */
export function originLabel(origin: string | null | undefined): string {
  return ORIGIN_LABELS[origin as BookingOriginFilter] ?? ORIGIN_LABELS.unknown;
}

const REASON_LABELS: Record<string, string> = {
  customer_request: __('The customer asked', 'minpin'),
  employee_unavailable: __('The employee is unavailable', 'minpin'),
  no_contact: __('The customer could not be reached', 'minpin'),
  mistake: __('Booked by mistake', 'minpin'),
  plans_changed: __('Plans changed', 'minpin'),
  other_time: __('Another time is needed', 'minpin'),
  unpaid: __('Not paid in time', 'minpin'),
};

/** What staff chooses from. */
export const STAFF_REASONS = ['customer_request', 'employee_unavailable', 'no_contact', 'mistake'].map(
  (value) => ({ value, label: REASON_LABELS[value] }),
);

/** "Booked by mistake. Sorry!"; '' when no reason was given. */
export function cancelReasonText({ reason, note }: BookingCancellation): string {
  return [REASON_LABELS[reason] ?? '', note].filter(Boolean).join('. ');
}

/** "Cancelled by Olena, 18 May 2026, 11:00". */
export function cancelledLine(cancellation: BookingCancellation | null | undefined, when: string): string {
  switch (cancellation?.by) {
    case 'customer':
      return sprintf(/* translators: %s: date and time. */ __('Cancelled by the customer, %s', 'minpin'), when);
    case 'system':
      return sprintf(/* translators: %s: date and time. */ __('Cancelled automatically, %s', 'minpin'), when);
    case 'staff':
      return cancellation.user_name
        ? sprintf(/* translators: 1: name of a user, 2: date and time. */ __('Cancelled by %1$s, %2$s', 'minpin'), cancellation.user_name, when)
        : sprintf(/* translators: %s: date and time. */ __('Cancelled by staff, %s', 'minpin'), when);
    default:
      return sprintf(/* translators: %s: date and time. */ __('Cancelled %s', 'minpin'), when);
  }
}
