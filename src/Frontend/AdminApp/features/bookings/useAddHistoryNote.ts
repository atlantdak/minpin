import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useRestClient } from '@web/providers/RestClientProvider';

export function useAddHistoryNote(bookingId: number) {
  const client = useRestClient();
  const queryClient = useQueryClient();
  return useMutation<unknown, Error, string>({
    mutationFn: (text) => client.post(`/bookings/${bookingId}/log`, { text }),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['bookings', bookingId] }),
  });
}
