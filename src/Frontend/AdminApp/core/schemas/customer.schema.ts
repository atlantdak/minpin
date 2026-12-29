import { z } from 'zod';
import { nullableIsoDateTime } from './primitives';

/**
 * Zod schema for a single customer entity returned by GET /customers/{id}
 * and the list endpoint GET /customers.
 *
 * PII fields (email, phone, phone_e164) are optional — the server omits them
 * when the requesting user lacks the `minpin_read_customers_pii` capability (D14).
 * They, `notes` and the dates are also nullable: CustomersSerializer sends null for an
 * empty value, and Customer::formatGmt writes "+00:00" offsets (spec F41).
 */
export const CustomerEntitySchema = z.object({
  id: z.number().int().positive(),
  name: z.string(),
  first_name: z.string(),
  last_name: z.string(),
  email: z.string().email().nullable().optional(),
  phone: z.string().nullable().optional(),
  phone_e164: z.string().nullable().optional(),
  notes: z.string().nullable().optional(),
  is_erased: z.boolean(),
  date_created_gmt: nullableIsoDateTime,
  date_modified_gmt: nullableIsoDateTime,
});

export type CustomerEntity = z.infer<typeof CustomerEntitySchema>;
