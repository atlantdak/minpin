import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useRestClient } from '@web/providers/RestClientProvider';
import type { BookingStatus, CancellationInput } from '@core/schemas/booking.schema';

interface TransitionVars {
  targetStatus: BookingStatus;
  /**
   * Change the status even though a reservation falls into an employee's break, after the admin
   * confirmed it. Reviving a cancelled, failed or draft booking re-checks its reservations.
   * Sent only when true.
   */
  confirm_break_overlap?: boolean;
  /** Why, when targetStatus is 'cancelled'. */
  cancellation?: CancellationInput;
}

export function useTransitionStatus(bookingId: number) {
  const client = useRestClient();
  const qc = useQueryClient();

  return useMutation<unknown, Error, TransitionVars>({
    mutationFn: ({ targetStatus, confirm_break_overlap, cancellation }) =>
      client.put(`/bookings/${bookingId}`, {
        status: targetStatus,
        ...(confirm_break_overlap ? { confirm_break_overlap: true } : {}),
        ...(cancellation ? { cancellation } : {}),
      }),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['bookings'] });
      qc.invalidateQueries({ queryKey: ['overview'] });
      qc.invalidateQueries({ queryKey: ['customers'] });
      qc.invalidateQueries({ queryKey: ['bookings', bookingId] });
    },
  });
}
