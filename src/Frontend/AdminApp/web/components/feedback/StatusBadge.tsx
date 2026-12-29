// src/Frontend/AdminApp/web/components/feedback/StatusBadge.tsx
import { BOOKING_STATUS_META } from '@core/schemas/booking.schema';
import type { BookingStatus } from '@core/schemas/booking.schema';
import { Badge, type BadgeTone } from '@web/components/ui/Badge';
import { bookingStatusTone } from '@web/components/ui/bookingStatusTone';

// ─── Generic variant badge ────────────────────────────────────────────

type Variant = 'success' | 'warning' | 'danger' | 'neutral' | 'info';

interface VariantProps {
  variant: Variant;
  children: React.ReactNode;
  status?: never;
  className?: string;
}

// Task 6 — one badge look: the variant names map onto the shared
// Badge tone set ('danger' has no direct tone; it is the same visual as 'error').
const VARIANT_TONE: Record<Variant, BadgeTone> = {
  success: 'success',
  warning: 'warning',
  danger:  'error',
  neutral: 'neutral',
  info:    'info',
};

// ─── FSM-aware booking status badge ──────────────────────────────────────────

interface StatusProps {
  status: BookingStatus;
  className?: string;
  variant?: never;
  children?: never;
}

type Props = VariantProps | StatusProps;

/**
 * Dual-mode badge component.
 *
 * Mode 1 — generic:        `<StatusBadge variant="success">Active</StatusBadge>`
 * Mode 2 — FSM-aware:      `<StatusBadge status="confirmed" />`
 *
 * FSM mode reads label/icon from BOOKING_STATUS_META and tone from the shared
 * bookingStatusTone() map. Accessible: role="status" + aria-label
 * with human label. Color is NOT the sole indicator — text label
 * always rendered.
 *
 * Task 6 (one table design system): both modes render through the single
 * Badge component so every status pill in the admin shares one CSS
 * implementation, regardless of which table/component renders it.
 */
export function StatusBadge(props: Props) {
  if ('status' in props && props.status !== undefined) {
    const { status, className = '' } = props as StatusProps;
    const meta = BOOKING_STATUS_META[status] ?? { label: status };
    const tone = bookingStatusTone(status);
    return (
      <Badge
        tone={tone}
        withDot
        role="status"
        aria-label={meta.label}
        className={`minpin-status-badge ${className}`.trim()}
      >
        {meta.icon && <span className="minpin-status-icon" aria-hidden="true">{meta.icon}</span>}
        {meta.label}
      </Badge>
    );
  }

  // Generic variant
  const { variant, children, className = '' } = props as VariantProps;
  return (
    <Badge tone={VARIANT_TONE[variant]} withDot className={className}>
      {children}
    </Badge>
  );
}
