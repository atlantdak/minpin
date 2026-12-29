// GET minpin/v1/payments and /payments/summary (PaymentsController.php).
import { z } from 'zod';
import { PaymentEntitySchema } from './payment.schema';

export const PaymentListItemSchema = PaymentEntitySchema.extend({
  refunded: z.string(),
  // Email and phone are there only for a viewer who may read contacts.
  customer: z.object({ name: z.string(), email: z.string().nullable().optional(), phone: z.string().nullable().optional() }),
  /** Made in the gateway's test mode: not money. */
  is_test: z.boolean(),
  booking_exists: z.boolean(),
});
export type PaymentListItem = z.infer<typeof PaymentListItemSchema>;

export const PaymentTotalsSchema = z.object({
  currency: z.string(),
  received: z.string(),
  refunded: z.string(),
  net: z.string(),
  payments: z.number(),
  refunds: z.number(),
});
export type PaymentTotals = z.infer<typeof PaymentTotalsSchema>;

export const PaymentSummarySchema = z.object({
  totals: z.array(PaymentTotalsSchema),
  gateways: z.array(z.string()),
});
export type PaymentSummary = z.infer<typeof PaymentSummarySchema>;

export interface PaymentFilters {
  search?: string;
  gateway?: string;
  status?: string;
  /** Whole days in the site's time zone, both included. */
  from?: string;
  to?: string;
}
