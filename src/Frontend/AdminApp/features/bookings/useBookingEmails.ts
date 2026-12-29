// The emails of one booking: what went out, what will, and the confirmation sent again.
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useRestClient } from '@web/providers/RestClientProvider';
import { BookingEmailsSchema, type BookingEmails } from '@core/schemas/bookingEmails.schema';

export function useBookingEmails(bookingId: number) {
  const client = useRestClient();
  return useQuery({
    queryKey: ['bookings', bookingId, 'emails'],
    queryFn: async (): Promise<BookingEmails> => BookingEmailsSchema.parse(await client.get<unknown>(`/bookings/${bookingId}/emails`)),
  });
}

export function useResendConfirmation(bookingId: number) {
  const client = useRestClient();
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (): Promise<BookingEmails> =>
      BookingEmailsSchema.parse(await client.post<unknown>(`/bookings/${bookingId}/resend-confirmation`, {})),
    // Whatever the answer: a failed send is in the history too.
    onSettled: () => queryClient.invalidateQueries({ queryKey: ['bookings', bookingId] }),
  });
}
