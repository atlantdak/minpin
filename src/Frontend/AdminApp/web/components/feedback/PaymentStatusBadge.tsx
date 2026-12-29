// src/Frontend/AdminApp/web/components/feedback/PaymentStatusBadge.tsx
import { __ } from '@wordpress/i18n';
import { Badge, type BadgeTone } from '@web/components/ui/Badge';

/**
 * Aggregate booking payment_status — 5-value server-computed enum from BookingsSerializer.
 * This is NOT the PHP PaymentStatus enum (which is a 5-state payment-transaction FSM).
 * No PHP enum exists for this set — labels are defined here in TS.
 *
 * Values: unpaid | partial | paid | partially_refunded | refunded
 */
export type BookingPaymentStatus =
  | 'unpaid'
  | 'partial'
  | 'paid'
  | 'partially_refunded'
  | 'refunded';

export const PAYMENT_STATUS_META: Record<BookingPaymentStatus, { label: string; color: string }> = {
  unpaid:             { label: __('Unpaid', 'minpin'),             color: 'gray'   },
  partial:            { label: __('Partially Paid', 'minpin'),     color: 'yellow' },
  paid:               { label: __('Paid', 'minpin'),               color: 'green'  },
  partially_refunded: { label: __('Partially Refunded', 'minpin'), color: 'purple' },
  refunded:           { label: __('Refunded', 'minpin'),           color: 'purple' },
};

// Task 6 — one badge look: map this component's own color words onto the
// shared Badge tone set so this renders with the same CSS as StatusBadge/Badge.
const COLOR_TONE: Record<string, BadgeTone> = {
  gray:   'neutral',
  yellow: 'warning',
  green:  'success',
  purple: 'violet',
};

interface Props {
  status: BookingPaymentStatus;
  className?: string;
}

/**
 * Payment status badge for the booking aggregate payment_status field.
 *
 * Mirrors StatusBadge FSM-mode pattern:
 * - role="status" + aria-label with human label
 * - Text label always rendered — color is NOT the sole indicator
 *
 * Renders through the shared Badge component (Task 6 — one CSS implementation
 * for every status/payment pill in the admin).
 */
export function PaymentStatusBadge({ status, className = '' }: Props) {
  const meta = PAYMENT_STATUS_META[status] ?? { label: status, color: 'gray' };
  const tone = COLOR_TONE[meta.color] ?? 'neutral';
  return (
    <Badge
      tone={tone}
      withDot
      role="status"
      aria-label={meta.label}
      className={`minpin-payment-status-badge minpin-payment-status--${meta.color} ${className}`.trim()}
    >
      {meta.label}
    </Badge>
  );
}
