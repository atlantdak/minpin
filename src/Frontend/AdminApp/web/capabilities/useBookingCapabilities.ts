import { useCan } from './useCan';
import type { BookingCapabilities } from '@core/types/boot-payload';

export function useBookingCapabilities(): BookingCapabilities {
  return {
    manage_bookings: useCan('minpin_manage_bookings'),
    read_bookings: useCan('minpin_read_bookings'),
    manage_customers: useCan('minpin_manage_customers'),
    manage_payments: useCan('minpin_manage_payments'),
    read_payments: useCan('minpin_read_payments'),
    read_customers_pii: useCan('minpin_read_customers_pii'),
    manage_options: useCan('manage_options'),
  };
}
