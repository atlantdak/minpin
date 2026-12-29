/**
 * useCreateBookingValidation — M3.1
 *
 * Aggregates form-level validation for the New Booking flow.
 * Returns issues list, canSubmit flag, and a per-reservation helper.
 *
 * Validation rules:
 *  - Missing customer → issue id 'customer'
 *  - Missing service per reservation → issue id '{reservationId}.service'
 *  - A service without a time → issue id '{reservationId}.time' (the time comes last on the screen, so
 *    a visit with a time has its employee and location settled)
 *  - A typed customer (no access to the customer list) needs a name and an email or a phone
 *  - canSubmit = issues.length === 0
 */

import { __, sprintf } from '@wordpress/i18n';
import { typedCustomerNeed, type TypedCustomer } from '../typedCustomer';

export interface ValidationIssue {
  /** Unique issue id — e.g. 'customer', 'r1.service' */
  id: string;
  /** Human-readable message */
  message: string;
  /** What is missing, for "Still needed: …" */
  need: string;
  /** Severity — 'error' prevents submit; 'warning' does not */
  severity: 'error' | 'warning';
}

export interface NewBookingFormLike {
  customer?: { id: number } | null;
  /** Set when the customer is typed instead of picked. */
  typedCustomer?: TypedCustomer;
  reservations?: Array<{
    /** Draft or entity id used as issue key */
    id?: string | number;
    service_id?: number | null;
    [key: string]: unknown;
  }>;
}

export interface UseCreateBookingValidationResult {
  issues: ValidationIssue[];
  canSubmit: boolean;
  /** Returns issues scoped to a specific reservation id (string or number). */
  warningsForReservation: (id: string | number) => ValidationIssue[];
}

export function useCreateBookingValidation(
  form: NewBookingFormLike,
): UseCreateBookingValidationResult {
  const issues: ValidationIssue[] = [];

  // Per-reservation: missing service
  const reservations = form.reservations ?? [];
  reservations.forEach((r, idx) => {
    const resId = r.id != null ? String(r.id) : `draft-${idx}`;
    if (!r.service_id || r.service_id <= 0) {
      issues.push({
        id: `${resId}.service`,
        message: sprintf(__('Visit %d: a service is required.', 'minpin'), idx + 1),
        need: __('a service', 'minpin'),
        severity: 'error',
      });
    } else if (!r.start_gmt && !(r.date && r.start_time && r.end_time)) {
      issues.push({
        id: `${resId}.time`,
        message: sprintf(__('Visit %d: a time is required.', 'minpin'), idx + 1),
        need: __('a time', 'minpin'),
        severity: 'error',
      });
    }
  });

  // Last: the sentence follows the steps of the page.
  const customerNeed = form.typedCustomer
    ? typedCustomerNeed(form.typedCustomer)
    : form.customer?.id ? null : __('a customer', 'minpin');
  if (customerNeed !== null) {
    issues.push({
      id: 'customer',
      message: __('A customer is required.', 'minpin'),
      need: customerNeed,
      severity: 'error',
    });
  }

  const canSubmit = issues.filter((i) => i.severity === 'error').length === 0;

  const warningsForReservation = (id: string | number): ValidationIssue[] => {
    const prefix = String(id) + '.';
    return issues.filter((i) => i.id.startsWith(prefix));
  };

  return { issues, canSubmit, warningsForReservation };
}
