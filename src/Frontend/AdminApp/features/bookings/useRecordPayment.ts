import { useRef } from 'react';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useRestClient } from '@web/providers/RestClientProvider';
import { PaymentEntitySchema, type PaymentEntity } from '../../core/schemas/payment.schema';
import type { ApiError } from '../../core/api/restClient';
import { generateIdempotencyKey } from '../../core/utils/idempotencyKey';

export interface RecordPaymentInput {
  amount: string;
  method: string;
  /** Y-m-d at the site. */
  paid_on: string;
  note?: string;
  /** The wrong record this one takes the place of. */
  replaces?: number;
}

const RETRIES = 3;

function useRefreshMoney() {
  const queryClient = useQueryClient();
  return () => {
    for (const key of ['bookings', 'payments', 'overview', 'customers']) void queryClient.invalidateQueries({ queryKey: [key] });
  };
}

/** Money received outside the site. The same input keeps its key, so trying again after a lost answer adds nothing. */
export function useRecordPayment(bookingId: number) {
  const client = useRestClient();
  const refresh = useRefreshMoney();
  const sent = useRef({ body: '', key: '' });

  return useMutation<PaymentEntity, Error, RecordPaymentInput>({
    mutationFn: async (input) => {
      const body = JSON.stringify(input);
      if (sent.current.body !== body) sent.current = { body, key: generateIdempotencyKey() };
      for (let attempt = 1; ; attempt++) {
        try {
          return PaymentEntitySchema.parse(await client.post<unknown>(
            '/payments/record',
            { booking_id: bookingId, ...input },
            { 'Idempotency-Key': sent.current.key },
          ));
        } catch (err) {
          if ((err as ApiError)?.code !== 'minpin_idempotency_in_progress' || attempt >= RETRIES) throw err;
          await new Promise((resolve) => setTimeout(resolve, attempt * 1000));
        }
      }
    },
    onSuccess: refresh,
  });
}

/** The payment never happened: its record stays, as cancelled. */
export function useCancelPaymentRecord() {
  const client = useRestClient();
  const refresh = useRefreshMoney();

  return useMutation<unknown, Error, number>({
    mutationFn: (paymentId) => client.post(`/payments/${paymentId}/cancel-record`, {}),
    onSuccess: refresh,
  });
}

/** Money held on the card: takes `amount` of it, or without one gives all of it back. */
export function useSettleHold(paymentId: number) {
  const client = useRestClient();
  const refresh = useRefreshMoney();

  return useMutation<PaymentEntity, Error, string | null>({
    mutationFn: async (amount) => PaymentEntitySchema.parse(amount === null
      ? await client.post<unknown>(`/payments/${paymentId}/release`, {})
      : await client.post<unknown>(`/payments/${paymentId}/capture`, { amount })),
    // Also after an error: the bank may have done it all the same.
    onSettled: refresh,
  });
}
