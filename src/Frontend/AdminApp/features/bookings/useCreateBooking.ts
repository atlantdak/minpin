// src/Frontend/AdminApp/features/bookings/useCreateBooking.ts
//
// Mutation hook — POST /bookings with an Idempotency-Key.
// Spec §4.2: invalidates ['bookings'] on success.
// Spec §2.10 / §6.2: reuses the SAME key on minpin_idempotency_in_progress retries.
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useRestClient } from '@web/providers/RestClientProvider';
import type { ApiError } from '../../core/api/restClient';
import { generateIdempotencyKey } from '../../core/utils/idempotencyKey';

/** Maximum number of retry attempts for minpin_idempotency_in_progress. */
const IDEMPOTENCY_MAX_RETRIES = 3;

/** Base backoff delay in ms. Attempt n uses n * BASE_DELAY (1 s, 2 s, 3 s). */
const IDEMPOTENCY_BASE_DELAY_MS = 1000;

function sleep(ms: number): Promise<void> {
  return new Promise((resolve) => setTimeout(resolve, ms));
}

/**
 * Wire shape for a single reservation item in POST /bookings.
 * Maps to BookingWritePipeline.php "toCreate" DTO (line 1070):
 *   service_id, employee_id, location_id, start_gmt, end_gmt, capacity.
 */
export interface ReservationInput {
  service_id: number;
  employee_id: number | null;
  location_id: number | null;
  /**
   * UTC ISO 8601 timestamp, e.g. "2026-05-01T10:00:00Z" — the picked slot's, or the manual time
   * converted from the row's time zone by reservationDraftToDto(). Null when the draft has no date or start time.
   */
  start_gmt: string | null;
  end_gmt: string | null;
  capacity?: number;
}

/**
 * POST /bookings request payload.
 *
 * PHP contract (BookingWritePipeline.php):
 *  - service_id: top-level, required on create; equals the first reservation's service_id.
 *  - customer_id: top-level; use this (not customer.id) for direct customer lookup.
 *  - reservations: array of ReservationInput DTOs.
 *  - coupon_code: optional string.
 *  - customer_notes, internal_notes: optional strings; the second is for staff only.
 */
export interface CreateBookingPayload {
  status: string;
  /** Top-level service_id (first reservation's service, required by PHP validation). */
  service_id: number;
  /** Top-level customer_id — PHP path 1 in matchOrCreateCustomer() (line 857). */
  customer_id?: number;
  /**
   * The customer typed on the form, for a viewer who has no access to the customer list. The server
   * finds or creates the customer. Never sent together with customer_id: a scoped viewer is refused
   * for the key alone (403 minpin_scope_forbidden_key).
   */
  customer?: { first_name: string; last_name?: string; email?: string; phone?: string };
  reservations: ReservationInput[];
  coupon_code?: string;
  customer_notes?: string;
  internal_notes?: string;
  /** Answers to the questions of add-ons, by the name of the question. */
  form_fields?: Record<string, string | string[] | boolean>;
  /**
   * Book into an employee's break anyway. The server honours it only for the admin actor
   * holding minpin_book_during_breaks; the screen sends it only after the admin confirmed the dialog.
   */
  confirm_break_overlap?: boolean;
}

/**
 * Mutation hook — POST /bookings.
 *
 * Generates a fresh Idempotency-Key per mutateAsync call and reuses the SAME
 * key on minpin_idempotency_in_progress retries.
 * Bounded retries: up to IDEMPOTENCY_MAX_RETRIES attempts with linear backoff.
 *
 * Returns the new booking's id on success.
 * Invalidation graph on success (§4.2): ['bookings'] — re-fetch list.
 */
export function useCreateBooking() {
  const client = useRestClient();
  const queryClient = useQueryClient();

  return useMutation<number, Error, CreateBookingPayload>({
    mutationFn: async (payload: CreateBookingPayload): Promise<number> => {
      // Generate key once — reused across retries so server deduplicates.
      const idempotencyKey = generateIdempotencyKey();
      let lastError: Error | null = null;

      for (let attempt = 1; attempt <= IDEMPOTENCY_MAX_RETRIES; attempt++) {
        try {
          const raw = await client.post<{ id: number }>(
            '/bookings',
            payload,
            { 'Idempotency-Key': idempotencyKey },
          );
          return raw.id;
        } catch (err) {
          const apiErr = err as ApiError;
          if (apiErr?.code === 'minpin_idempotency_in_progress' && attempt < IDEMPOTENCY_MAX_RETRIES) {
            lastError = apiErr;
            await sleep(attempt * IDEMPOTENCY_BASE_DELAY_MS);
            continue;
          }
          // Non-retryable or cap reached — re-throw.
          throw err;
        }
      }

      // Reached only if all retries exhausted on minpin_idempotency_in_progress.
      throw lastError ?? new Error('Booking creation failed after retries.');
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['bookings'] });
      queryClient.invalidateQueries({ queryKey: ['overview'] });
      queryClient.invalidateQueries({ queryKey: ['customers'] });
    },
  });
}
