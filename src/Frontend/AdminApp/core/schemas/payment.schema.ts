// src/Frontend/AdminApp/core/schemas/payment.schema.ts
import { z } from 'zod';
import { nullableIsoDateTime } from './primitives';

// Payment transaction FSM: PHP PaymentStatus. authorized: held on the card, not income
export const PaymentStatusEnum = z.enum(['pending', 'processing', 'authorized', 'completed', 'failed', 'cancelled']);
export type PaymentStatus = z.infer<typeof PaymentStatusEnum>;

export const PaymentEntitySchema = z.object({
  id: z.number().int().positive(),
  booking_id: z.number().int().positive(),
  status: PaymentStatusEnum,
  amount: z.string().regex(/^\d+(\.\d{1,2})?$/),
  currency: z.string().length(3),
  gateway: z.string(),
  gateway_transaction_id: z.string().nullable().optional(),
  /** Where the payment is seen at its gateway; only when it says so and the viewer may open it. */
  gateway_url: z.string().url().nullable().optional(),
  /** MinPin only records a refund of this payment: the money is returned by hand. */
  refund_by_hand: z.boolean().optional(),
  /** A person wrote it down, so it can be corrected. */
  recorded_by_hand: z.boolean().optional(),
  /** The official receipt, when the gateway gave its address. */
  receipt_url: z.string().url().nullable().optional(),
  /** When the bank gives the held money back by itself. */
  held_until_gmt: nullableIsoDateTime.optional(),
  /** Staff can take the held money or release it from here. */
  can_settle_hold: z.boolean().optional(),
  /** Asked already, and the bank has not finished. */
  hold_waiting: z.boolean().optional(),
  note: z.string().nullable().optional(),
  module_type: z.string().optional(),
  // PaymentsSerializer::formatGmt() returns null for an empty timestamp.
  date_created_gmt: nullableIsoDateTime,
  date_processed_gmt: nullableIsoDateTime.optional(),
});
export type PaymentEntity = z.infer<typeof PaymentEntitySchema>;

// Refund FSM: 3 statuses — canonical from PHP RefundsSerializer enum (pending|completed|failed)
// Note: 'cancelled' is NOT included — PHP side uses 'failed' to cover gateway rejection/void
export const RefundStatusEnum = z.enum(['pending', 'completed', 'failed']);
export type RefundStatus = z.infer<typeof RefundStatusEnum>;

export const RefundEntitySchema = z.object({
  id: z.number().int().positive(),
  payment_id: z.number().int().positive(),
  booking_id: z.number().int().positive(),
  amount: z.string().regex(/^\d+(\.\d{1,2})?$/),
  currency: z.string().length(3),
  status: RefundStatusEnum,
  reason: z.string().optional(),
  // Refund::getCreatedBy() is ?int (edit context); RefundsSerializer::formatGmt() returns null.
  created_by: z.number().int().nullable().optional(),
  date_created_gmt: nullableIsoDateTime,
  date_completed_gmt: nullableIsoDateTime.optional(),
});
export type RefundEntity = z.infer<typeof RefundEntitySchema>;
