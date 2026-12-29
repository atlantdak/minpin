// src/Frontend/AdminApp/web/features/bookings/paymentMath.ts
//
// The Payment card's arithmetic (Stage 2, Task 11), in whole cents only — see
// moneyToCents in core/format/money.ts for why floats are not used.

import { moneyToCents } from '@core/format/money';
import type { BookingEntity, BookingStatus } from '@core/schemas/booking.schema';
import type { PaymentEntity, RefundEntity } from '@core/schemas/payment.schema';
import type { BookingCapabilities } from '@core/types/boot-payload';

/** The Payment card is for a viewer who may read OR manage payments; hidden otherwise (D18). */
export function canSeePayments(capabilities: Pick<BookingCapabilities, 'read_payments' | 'manage_payments'>): boolean {
  return Boolean(capabilities.read_payments || capabilities.manage_payments);
}

/**
 * Refunds that already hold money on a payment. The server refuses a refund larger than
 * payment − (completed + pending refunds) (RefundIssuanceService), so the dialog uses the same rule.
 */
const HOLDING_REFUND_STATUSES: ReadonlySet<string> = new Set(['completed', 'pending']);

/** A cancelled, failed, or refunded booking owes nothing: no "Amount due" row. */
const NO_DUE_STATUSES: ReadonlySet<BookingStatus> = new Set<BookingStatus>(['cancelled', 'failed', 'refunded']);

/** How much of a payment can still be refunded, in cents (never negative). */
export function refundableCents(payment: PaymentEntity, refunds: RefundEntity[]): number {
  const held = refunds
    .filter((r) => r.payment_id === payment.id && HOLDING_REFUND_STATUSES.has(r.status))
    .reduce((sum, r) => sum + moneyToCents(r.amount), 0);
  return Math.max(0, moneyToCents(payment.amount) - held);
}

/** The "Refund" button: a completed payment with something left to refund, for a viewer who may refund. */
export function canRefundPayment(payment: PaymentEntity, refunds: RefundEntity[], canManagePayments: boolean): boolean {
  return canManagePayments && payment.status === 'completed' && refundableCents(payment, refunds) > 0;
}

export interface PaymentSummary {
  discountCents: number;
  taxCents: number;
  totalCents: number;
  /** Completed payments. */
  paidCents: number;
  /** Completed refunds. */
  refundedCents: number;
  /** Held on cards and not taken: not paid yet. */
  heldCents: number;
  /** max(0, total − paid). */
  dueCents: number;
  /** What a person may still record: the server counts refunded money as not paid (ManualPayments). */
  recordableCents: number;
  /** Paid and not returned on top of the price, for example after a coupon was added. */
  overpaidCents: number;
  /** The highlighted "Amount due" row is shown (not for cancelled or failed bookings). */
  showDue: boolean;
  /** Nothing is due and something was paid: the row reads "Paid in full". */
  paidInFull: boolean;
}

export function summarizeBookingPayments(
  booking: Pick<BookingEntity, 'status' | 'totals' | 'payments' | 'refunds'>,
): PaymentSummary {
  const paidCents = (booking.payments ?? [])
    .filter((p) => p.status === 'completed')
    .reduce((sum, p) => sum + moneyToCents(p.amount), 0);
  const heldCents = (booking.payments ?? [])
    .filter((p) => p.status === 'authorized')
    .reduce((sum, p) => sum + moneyToCents(p.amount), 0);
  const refundedCents = (booking.refunds ?? [])
    .filter((r) => r.status === 'completed')
    .reduce((sum, r) => sum + moneyToCents(r.amount), 0);
  const totalCents = moneyToCents(booking.totals?.total);
  const dueCents = Math.max(0, totalCents - paidCents);

  return {
    discountCents: moneyToCents(booking.totals?.discount),
    taxCents: moneyToCents(booking.totals?.tax),
    totalCents,
    paidCents,
    refundedCents,
    heldCents,
    dueCents,
    recordableCents: Math.max(0, totalCents - paidCents + refundedCents),
    overpaidCents: Math.max(0, paidCents - refundedCents - totalCents),
    showDue: !NO_DUE_STATUSES.has(booking.status),
    paidInFull: dueCents === 0 && paidCents > refundedCents,
  };
}
