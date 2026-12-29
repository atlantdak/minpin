// src/Frontend/AdminApp/web/features/bookings/CouponField.tsx
//
// M3.6: Refactored from blur-validation to explicit Apply/Remove flow.
// - Explicit "Apply" button instead of on-blur validation.
// - Success state shows a tag with discount info + "Remove" button.

import React, { useState } from 'react';
import { Button } from '@web/components/ui/Button';
import { __, sprintf } from '@wordpress/i18n';

export interface CouponValidationResult {
  valid: boolean;
  /**
   * `discount` of the answer: money, or the number of percent.
   */
  discount?: string;
  /**
   * The same as `discount`.
   */
  discount_amount?: string;
  /** "percentage" or "fixed". */
  discount_type?: string;
  /** Set for a percentage. */
  percent_off?: string;
  /** Services the coupon is for, of those asked about. */
  applies_to?: number[];
  error_code?: string;
  error_message?: string;
}

export interface CouponFieldProps {
  /** Current coupon code string (controlled). */
  value: string;
  /** Called when the text input changes. */
  onChange: (v: string) => void;
  /**
   * Called when validation succeeds (result.valid === true).
   * Parent uses this to store the coupon result in booking form state.
   */
  onValidated: (info: CouponValidationResult) => void;
  /**
   * Async function that hits POST /coupons/validate.
   */
  onApplyValidate?: (code: string) => Promise<CouponValidationResult>;
}

/**
 * Controlled coupon-code input with explicit Apply/Remove flow.
 *
 * States:
 *  - idle: no validation run yet (or code cleared)
 *  - loading: validating after Apply click
 *  - applied: success tag shown with discount info + Remove button
 *  - invalid: inline error message shown
 */
export function CouponField({ value, onChange, onValidated, onApplyValidate }: CouponFieldProps) {
  const [error, setError] = useState<string | null>(null);
  const [appliedInfo, setAppliedInfo] = useState<CouponValidationResult | null>(null);
  const [loading, setLoading] = useState(false);

  const handleApply = async () => {
    if (!value.trim() || !onApplyValidate) return;

    setLoading(true);
    setError(null);
    setAppliedInfo(null);

    try {
      const result = await onApplyValidate(value.trim());
      if (result.valid) {
        setAppliedInfo(result);
        onValidated(result);
      } else {
        setError(result.error_message ?? __('Invalid coupon code.', 'minpin'));
      }
    } catch {
      setError(__('Failed to validate coupon. Please try again.', 'minpin'));
    } finally {
      setLoading(false);
    }
  };

  const handleRemove = () => {
    setAppliedInfo(null);
    setError(null);
    onChange('');
    // Notify parent that discount has been removed by calling onValidated with invalid result
    onValidated({ valid: false });
  };

  // Format the success tag text
  const successLabel = (() => {
    if (!appliedInfo) return '';
    if (appliedInfo.percent_off) return sprintf(/* translators: %s: discount, like 10%. */ __('−%s off the subtotal', 'minpin'), `${appliedInfo.percent_off}%`);
    const amount = appliedInfo.discount ?? appliedInfo.discount_amount;
    if (amount) return sprintf(/* translators: %s: discount, like 5.00. */ __('−%s off', 'minpin'), String(amount));
    return __('Applied', 'minpin');
  })();

  return (
    <div className="coupon-field">
      <label htmlFor="minpin-coupon-code" className="coupon-field__label">
        {__('Coupon code', 'minpin')}
      </label>

      {appliedInfo ? (
        // Applied state: success tag + Remove button
        <div className="coupon-field__applied" data-testid="coupon-applied">
          <span className="coupon-field__success-tag" data-testid="coupon-success-tag">
            {value}
            {successLabel && <span className="coupon-field__success-detail"> · {successLabel}</span>}
          </span>
          <button
            type="button"
            className="btn btn--subtle btn--sm"
            onClick={handleRemove}
            aria-label={__('Remove coupon', 'minpin')}
            data-testid="coupon-remove"
          >
            {__('Remove', 'minpin')}
          </button>
        </div>
      ) : (
        // Idle / invalid state: input + Apply button
        <div className="coupon-field__input-row">
          <input
            id="minpin-coupon-code"
            type="text"
            className="coupon-field__input bk-input"
            value={value}
            onChange={(e) => {
              setError(null);
              onChange((e.target as HTMLInputElement).value);
            }}
            aria-label={__('Coupon code', 'minpin')}
            aria-describedby={error ? 'minpin-coupon-error' : undefined}
            aria-invalid={error != null}
            disabled={loading}
            placeholder={__('Enter coupon code', 'minpin')}
          />
          <Button
            variant="outline"
            size="sm"
            onClick={() => void handleApply()}
            disabled={loading || !value.trim()}
            data-testid="coupon-apply"
          >
            {loading
              ? <span role="status" aria-label={__('Validating…', 'minpin')}>…</span>
              : __('Apply', 'minpin')}
          </Button>
        </div>
      )}

      {error && (
        <div
          id="minpin-coupon-error"
          className="coupon-field__error"
          role="alert"
          data-testid="coupon-error"
        >
          {error}
        </div>
      )}
    </div>
  );
}
