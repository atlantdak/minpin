// The "⋯" menu of one booking in a list — the same on the table row and on the phone card.
import { __ } from '@wordpress/i18n';
import type { BookingEntity } from '@core/schemas/booking.schema';

export function bookingMenuItems(
  booking: BookingEntity,
  onOpen: (id: number) => void,
  onOpenCustomer?: (customerId: number) => void,
) {
  const customerId = booking.customer.id;
  return [
    { id: 'open', label: __('Open booking', 'minpin'), onSelect: () => onOpen(booking.id) },
    ...(onOpenCustomer && customerId
      ? [{ id: 'customer', label: __('Open customer', 'minpin'), onSelect: () => onOpenCustomer(customerId) }]
      : []),
  ];
}
