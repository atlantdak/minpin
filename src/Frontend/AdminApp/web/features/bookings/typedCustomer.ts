// typedCustomer.ts — the customer of a new booking, typed by a viewer without the customer list.
import { __ } from '@wordpress/i18n';
import type { CreateBookingPayload } from '@/features/bookings/useCreateBooking';

export interface TypedCustomer {
  first_name: string;
  last_name: string;
  email: string;
  phone: string;
}

export const EMPTY_TYPED_CUSTOMER: TypedCustomer = { first_name: '', last_name: '', email: '', phone: '' };

const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

/** What is still missing, or null. The same rule as a new customer: a name, and an email or a phone. */
export function typedCustomerNeed(customer: TypedCustomer): string | null {
  const email = customer.email.trim();
  if (customer.first_name.trim() === '') return __('a customer name', 'minpin');
  if (email === '' && customer.phone.trim() === '') return __('an email or a phone', 'minpin');
  if (email !== '' && !EMAIL.test(email)) return __('a correct email', 'minpin');
  return null;
}

/** Only what was filled in. */
export function typedCustomerPayload(customer: TypedCustomer): NonNullable<CreateBookingPayload['customer']> {
  const filled = Object.entries(customer)
    .map(([key, value]) => [key, value.trim()] as const)
    .filter(([, value]) => value !== '');
  return { first_name: customer.first_name.trim(), ...Object.fromEntries(filled) };
}

export function typedCustomerName(customer: TypedCustomer): string {
  return `${customer.first_name} ${customer.last_name}`.trim();
}
