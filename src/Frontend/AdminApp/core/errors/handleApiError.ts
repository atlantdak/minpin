import type { ApiError } from '../api/restClient';
import type { ApiErrorContext, ApiErrorResult, Reaction } from './types';

/**
 * Maps minpin_* error codes to UI reactions per spec §6.2 reaction table.
 * Unknown codes fall back to toast-error.
 */
const REACTION_MAP: Record<string, Reaction> = {
  minpin_idempotency_in_progress:   'toast-error',
  minpin_idempotency_conflict:      'banner',
  minpin_invalid_status_transition: 'refresh-allowed-actions',
  minpin_coupon_locked:             'inline-error',
  minpin_coupon_invalid:            'inline-error',
  minpin_coupon_expired:            'inline-error',
  minpin_coupon_max_uses:           'inline-error',
  minpin_rate_limited:              'retry',
  minpin_forbidden:                 'toast-error',
  minpin_insufficient_capability:   'toast-error',
  minpin_customer_not_found:        'banner',
  minpin_booking_not_found:         'banner',
  minpin_retention_required:        'banner',
  minpin_refund_exceeds_remaining:  'inline-error',
  minpin_refund_gateway_failed:     'toast-error',
  minpin_invalid_refund_amount:     'inline-error',
  minpin_invalid_timezone:          'inline-error',
  minpin_dst_ambiguous:             'inline-error',
  minpin_dst_nonexistent:           'inline-error',
};

/**
 * Converts an ApiError into a structured ApiErrorResult with a reaction hint.
 * All UI components consume this result to decide how to display the error.
 *
 * @param error  - Extended ApiError from RestClient (§6.1 / Task 1.6)
 * @param _ctx   - Context about what resource/action triggered the error
 * @returns ApiErrorResult with reaction, kind, message, and optional data
 */
export function handleApiError(error: ApiError, _ctx: ApiErrorContext): ApiErrorResult {
  const mapped = REACTION_MAP[error.code];
  const reaction: Reaction = mapped ?? 'toast-error';
  const kind = mapped !== undefined ? error.code : 'unknown';

  return {
    kind,
    reaction,
    message: error.message,
    data: error.data ?? undefined,
  };
}
