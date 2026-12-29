import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useRestClient } from '@web/providers/RestClientProvider';
import type { BookingStatus, CancellationInput, ReservationEntity, ReservationDraft } from '@core/schemas/booking.schema';

interface UpdateBookingBody {
  status?: BookingStatus;
  /** Why, with status 'cancelled'. */
  cancellation?: CancellationInput;
  reservations?: (ReservationEntity | ReservationDraft)[];
  coupon_code?: string | null;
  /** The customer's own note. */
  customer_notes?: string;
  /** For staff only. */
  internal_notes?: string;
  /** Save into an employee's break anyway, after the admin confirmed it. */
  confirm_break_overlap?: boolean;
}

export function useUpdateBooking(bookingId: number) {
  const client = useRestClient();
  const qc = useQueryClient();

  return useMutation<unknown, Error, UpdateBookingBody>({
    // No Idempotency-Key on PUT
    mutationFn: (body) => client.put(`/bookings/${bookingId}`, body),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['bookings'] });
      qc.invalidateQueries({ queryKey: ['overview'] });
      qc.invalidateQueries({ queryKey: ['customers'] });
      qc.invalidateQueries({ queryKey: ['bookings', bookingId] });
      qc.invalidateQueries({ queryKey: ['availability'] });
    },
  });
}
