// usePendingBookings.ts — how many bookings wait for a confirmation, for the menu.
//
// The same request as the count of the "To confirm" tab, so the two never differ and one answer
// serves both. It lives under the bookings key: every change of a booking refreshes it.
import { useBookings } from '@/features/bookings/booking-queries';
import { TO_CONFIRM_STATUSES } from '@web/features/bookings/filters/bookingPresets';

export const PENDING_COUNT_PARAMS = { status: TO_CONFIRM_STATUSES, per_page: 1 };

/** 0 while unknown, on an error and for a viewer who may not read bookings. */
export function usePendingBookings(enabled: boolean): number {
  const { data } = useBookings({ ...PENDING_COUNT_PARAMS }, { enabled });
  return enabled ? data?.totalItems ?? 0 : 0;
}
