// src/Frontend/AdminApp/features/bookings/useCreateRefund.ts
//
// Admin-initiated refund creation scoped to a specific booking.
// Spec §2.8: POST /refunds — Idempotency-Key required.
// Spec §4.2: invalidates BOTH ['bookings', bookingId] AND ['bookings'] on success.
// Spec §5.f step 5: ['bookings'] list invalidation triggers auto-refunded status refresh.
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useRestClient } from '@web/providers/RestClientProvider';
import { RefundEntitySchema, type RefundEntity } from '../../core/schemas/payment.schema';
import type { ApiError } from '../../core/api/restClient';
import { generateIdempotencyKey } from '../../core/utils/idempotencyKey';

export interface CreateRefundInput {
  payment_id: number;
  amount: string;
  reason?: string;
  gateway_refund_id?: string | null;
  /** Everything paid goes back, and the visit still takes place. */
  keep_booking?: boolean;
}

/** Maximum number of retry attempts for minpin_idempotency_in_progress. */
const IDEMPOTENCY_MAX_RETRIES = 3;

/** Base backoff delay in ms. Attempt n uses n * BASE_DELAY (1 s, 2 s, 3 s). */
const IDEMPOTENCY_BASE_DELAY_MS = 1000;

function sleep(ms: number): Promise<void> {
  return new Promise((resolve) => setTimeout(resolve, ms));
}

/**
 * Booking-scoped refund creation hook.
 *
 * Generates a fresh `crypto.randomUUID()` Idempotency-Key per mutateAsync call
 * and reuses the SAME key on minpin_idempotency_in_progress retries.
 * Bounded retries: up to IDEMPOTENCY_MAX_RETRIES attempts with linear backoff.
 *
 * Invalidation graph on success (§4.2):
 *   ['bookings', bookingId] — re-fetch detail view (refunds[] embed updates).
 *   ['bookings']            — re-fetch list (payment_status column may become 'refunded').
 */
export function useCreateRefund(bookingId: number) {
  const client = useRestClient();
  const queryClient = useQueryClient();

  return useMutation<RefundEntity, Error, CreateRefundInput>({
    mutationFn: async (input: CreateRefundInput): Promise<RefundEntity> => {
      // Generate key once — reused across retries so server deduplicates.
      const idempotencyKey = generateIdempotencyKey();
      let lastError: Error | null = null;

      for (let attempt = 1; attempt <= IDEMPOTENCY_MAX_RETRIES; attempt++) {
        try {
          const raw = await client.post<unknown>(
            '/refunds',
            input,
            { 'Idempotency-Key': idempotencyKey },
          );
          return RefundEntitySchema.parse(raw);
        } catch (err) {
          const apiErr = err as ApiError;
          if (apiErr?.code === 'minpin_idempotency_in_progress' && attempt < IDEMPOTENCY_MAX_RETRIES) {
            lastError = apiErr;
            await sleep(attempt * IDEMPOTENCY_BASE_DELAY_MS);
            continue;
          }
          // Non-retryable or cap reached — re-throw so handleApiError surfaces it.
          throw err;
        }
      }

      // Reached only if all retries exhausted on minpin_idempotency_in_progress.
      throw lastError ?? new Error('Refund request failed after retries.');
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['bookings', bookingId] });
      queryClient.invalidateQueries({ queryKey: ['bookings'] });
      queryClient.invalidateQueries({ queryKey: ['overview'] });
      queryClient.invalidateQueries({ queryKey: ['customers'] });
    },
  });
}
