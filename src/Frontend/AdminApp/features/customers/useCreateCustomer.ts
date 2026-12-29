import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useRestClient } from '@web/providers/RestClientProvider';
import { CustomerEntitySchema, type CustomerEntity } from '../../core/schemas/customer.schema';
import { generateIdempotencyKey } from '../../core/utils/idempotencyKey';

export interface CreateCustomerInput {
  first_name: string;
  last_name: string;
  email?: string;
  phone?: string;
  notes?: string;
}

export interface CreateCustomerResult {
  customer: CustomerEntity;
  /** HTTP status code: 201 = newly created, 200 = matched existing record by email. */
  status: number;
}

/**
 * Mutation hook — POST /customers with an Idempotency-Key.
 *
 * The server returns 201 for a newly created customer and 200 when it matches
 * an existing customer by email. The hook exposes both the customer entity and
 * the HTTP status code so callers can distinguish the two cases.
 *
 * On success, invalidates ['customers', 'search'] so typeahead results refresh (§4.2).
 */
export function useCreateCustomer() {
  const client = useRestClient();
  const qc = useQueryClient();

  return useMutation<CreateCustomerResult, Error, CreateCustomerInput>({
    mutationFn: async (input) => {
      const idempotencyKey = generateIdempotencyKey();
      const { data: raw, status } = await client.postWithMeta<unknown>(
        '/customers',
        input,
        { 'Idempotency-Key': idempotencyKey },
      );
      const customer = CustomerEntitySchema.parse(raw);
      return { customer, status };
    },
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['customers', 'search'] });
    },
  });
}
