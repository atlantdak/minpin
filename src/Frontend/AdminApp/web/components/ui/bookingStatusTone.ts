import { __ } from '@wordpress/i18n';
import type { BadgeTone } from './Badge';
import type { BookingStatus } from '@core/schemas/booking.schema';

/**
 * Maps booking FSM status to Badge tone.
 *
 * The tone only repeats what the label says; a status is always written out.
 *
 * - confirmed is the brand green: the booking stands;
 * - completed is blue (info), so the two never look alike side by side;
 * - refunded is violet, apart from completed; the payment badge matches it.
 */
const TONE: Record<BookingStatus, BadgeTone> = {
  draft:     'neutral',
  pending:   'warning',
  'on-hold': 'warning',
  confirmed: 'brand',
  completed: 'info',
  'no-show': 'warning',
  cancelled: 'neutral',
  failed:    'error',
  refunded:  'violet',
};

const LABEL: Record<BookingStatus, string> = {
  draft:     __('Draft', 'minpin'),
  pending:   __('Pending', 'minpin'),
  'on-hold': __('On-hold', 'minpin'),
  confirmed: __('Confirmed', 'minpin'),
  completed: __('Completed', 'minpin'),
  'no-show': __('No-show', 'minpin'),
  cancelled: __('Cancelled', 'minpin'),
  failed:    __('Failed', 'minpin'),
  refunded:  __('Refunded', 'minpin'),
};

export function bookingStatusTone(status: BookingStatus): BadgeTone {
  return TONE[status];
}

export function bookingStatusLabel(status: BookingStatus): string {
  return LABEL[status];
}
