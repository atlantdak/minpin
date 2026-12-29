// src/Frontend/AdminApp/web/features/coupons/useValidateCoupon.ts
//
// Task 8.4 — useValidateCoupon hook.
// Spec §5.e step 6: validate coupon code on blur in BookingNewView.
// Spec §2.10: all POSTs require an Idempotency-Key header.
//
// Returns an async validator function so CouponField can call it on blur.
// The hook reads the client from context (useRestClient) — no props threading.
//
// PHP contract (CouponsValidateController.php):
//  Request:  { code: string, visits?: { service_id, date: Y-m-d | null }[] }
//  Success:  { valid: true, discount: string, discount_type: string, applies_to: number[] }
//  Error:    WP_Error (HTTP 400) with code + message fields
import { useRestClient } from '@web/providers/RestClientProvider';
import { generateIdempotencyKey } from '@core/utils/idempotencyKey';
import type { ApiError } from '@core/api/restClient';

/** A coupon may be for some services and for some dates, so it is asked about visits. */
export interface CouponVisit {
  service_id: number;
  /** Y-m-d, null while no day is chosen. */
  date: string | null;
}

/**
 * Response shape returned by CouponsValidateController on success.
 * Mapped by this hook from the raw PHP response.
 */
export interface CouponValidationResponse {
  valid: boolean;
  /**
   * Human-readable discount amount string (e.g. "15.00").
   * Present when valid === true.
   * Note: PHP returns this as `discount` (not `discount_amount`).
   */
  discount?: string;
  /** The same as `discount`: CouponField reads both. */
  discount_amount?: string;
  /**
   * Discount type: "percentage" or "fixed".
   * Present when valid === true.
   */
  discount_type?: string;
  /** The number of percent, for a percentage. */
  percent_off?: string;
  /** Services the coupon is for, of those asked about. */
  applies_to?: number[];
  /** For each visit asked about, whether the coupon discounts it. */
  covers?: boolean[];
  /** Machine-readable error code — present when valid === false. */
  error_code?: string;
  /** Human-readable error message — present when valid === false. */
  error_message?: string;
}

/**
 * useValidateCoupon — returns a stateless async validator function.
 *
 * Usage:
 *   const validateCoupon = useValidateCoupon();
 *   const result = await validateCoupon('SAVE10', [{ service_id: 1, date: '2027-01-15' }]);
 *
 * Each call generates a fresh Idempotency-Key so the server can deduplicate
 * rapid double-submits while still allowing the user to retry with different codes.
 *
 * On network / 4xx error, maps to { valid: false, error_code, error_message }
 * so callers never need to handle thrown errors for business-logic failures.
 * Pure network failures (no response) still throw.
 */
export function useValidateCoupon() {
  const client = useRestClient();

  return async (code: string, visits: CouponVisit[] = []): Promise<CouponValidationResponse> => {
    try {
      // PHP success response: { valid: true, discount, discount_type, applies_to }
      const raw = await client.post<{
        valid?: boolean;
        discount?: string;
        discount_type?: string;
        applies_to?: number[];
        covers?: boolean[];
      }>(
        '/coupons/validate',
        { code, ...(visits.length > 0 ? { visits } : {}) },
        { 'Idempotency-Key': generateIdempotencyKey() },
      );
      return {
        valid: true,
        discount: raw.discount,
        // CouponField reads both.
        discount_amount: raw.discount,
        discount_type: raw.discount_type,
        ...(raw.discount_type === 'percentage' ? { percent_off: raw.discount } : {}),
        applies_to: raw.applies_to,
        ...(raw.covers ? { covers: raw.covers } : {}),
      };
    } catch (err) {
      // ApiError (4xx) — map to invalid result with error info.
      const apiErr = err as ApiError;
      if (apiErr?.code) {
        return {
          valid: false,
          error_code: apiErr.code,
          error_message: apiErr.message,
        };
      }
      // Pure network failure — re-throw so CouponField can show generic error.
      throw err;
    }
  };
}
