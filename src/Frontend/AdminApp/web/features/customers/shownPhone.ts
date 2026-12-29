// shownPhone.ts — a customer's phone. One given in the booking form is kept only with its country code.
import type { CustomerEntity } from '@core/schemas/customer.schema';

export function shownPhone(customer: Pick<CustomerEntity, 'phone' | 'phone_e164'>): string | null {
  return customer.phone || customer.phone_e164 || null;
}
