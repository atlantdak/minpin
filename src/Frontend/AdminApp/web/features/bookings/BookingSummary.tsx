// BookingSummary.tsx — M3.7: Extended with rail variant, warnings, tax, deposit due.
//
// Spec §3.3: displayed below ReservationBuilder in BookingNewView.
// Spec §5.e steps 3-7: shows subtotal, optional discount, tax, total, deposit.
// M3.7: Added `warnings`, `sticky`, `reservationsCount`, `tax`, `depositDue` props.
//
// TODO(5b-3b-m8-followup): real-time pricing preview pending
// service-price endpoint integration.

import React from 'react';
import type { ReservationDraft } from '@core/schemas/booking.schema';
import { MoneyDisplay } from '@web/components/ui/MoneyDisplay';
import { centsToAmount, moneyToCents } from '@core/format/money';
import type { ValidationIssue } from './hooks/useCreateBookingValidation';
import { __ } from '@wordpress/i18n';

export interface BookingSummaryProps {
  /** What was chosen, one row each; a row without a value says what to do (`missing`) and leads there. */
  lines?: Array<{ label: string; value: string | null; missing: string; onMissing?: () => void }>;
  /** Current list of reservation drafts to sum prices from. */
  reservations: ReservationDraft[];
  /** ISO 4217 currency code (e.g. "USD"). Used when a draft lacks its own currency. */
  currency: string;
  /**
   * Coupon discount amount as a decimal string (e.g. "15.00").
   * When provided, a Discount row is rendered and the grand total is reduced accordingly.
   */
  couponDiscount?: string;
  /**
   * M3.7: Validation issues to render as warnings list at the bottom.
   */
  warnings?: ValidationIssue[];
  /**
   * M3.7: When true, component gets a sticky class for sticky right-rail positioning.
   */
  sticky?: boolean;
  /**
   * M3.7: Number of reservations in the booking (for count display).
   */
  reservationsCount?: number;
  /**
   * M3.7: Tax amount as decimal string. No row when absent.
   */
  tax?: string;
  /**
   * M3.7: Deposit due amount as decimal string.
   */
  depositDue?: string;
}

export function BookingSummary({
  lines,
  reservations,
  currency,
  couponDiscount,
  warnings,
  sticky,
  reservationsCount,
  tax,
  depositDue,
}: BookingSummaryProps) {
  // Determine whether all drafts have known prices.
  const hasUnknownPrices =
    reservations.length > 0 &&
    reservations.some((r) => r.price === undefined || r.price === null);

  // Whole cents: summing decimal strings as floats drifts (0.7 + 0.1 ≠ 0.8).
  const subtotal = reservations.reduce((acc, r) => acc + moneyToCents(r.price), 0);
  const discount = moneyToCents(couponDiscount);
  const taxAmount = moneyToCents(tax);
  const grandTotal = Math.max(0, subtotal - discount + taxAmount);

  const classes = ['booking-summary', sticky ? 'booking-summary--sticky' : ''].filter(Boolean).join(' ');

  return (
    <div className={classes} data-testid="booking-summary-container">
      <table className="minpin-booking-summary">
        <tbody>
          {lines?.map((line, index) => (
            <tr key={index}>
              <td>{line.label}</td>
              <td className={line.value === null ? 'nb-missing' : undefined}>{line.value ?? (line.onMissing
                ? <button type="button" className="nb-link" onClick={line.onMissing}>{line.missing}</button>
                : line.missing)}</td>
            </tr>
          ))}
          {/* Reservations count row */}
          {reservationsCount != null && (
            <tr>
              <td>{__('Visits', 'minpin')}</td>
              <td data-testid="summary-reservations-count">{reservationsCount}</td>
            </tr>
          )}

          {/* With the visits named above, a subtotal equal to the total says nothing. */}
          {(!lines || discount > 0 || reservations.length > 1) && (
            <tr>
              <td>{__('Subtotal', 'minpin')}</td>
              <td data-testid="summary-subtotal">
                {hasUnknownPrices ? (
                  <span className="minpin-booking-summary__placeholder" data-testid="summary-placeholder">
                    {lines ? '—' : __('Calculating on save', 'minpin')}
                  </span>
                ) : (
                  <MoneyDisplay amount={centsToAmount(subtotal)} currency={currency} />
                )}
              </td>
            </tr>
          )}

          {discount > 0 && (
            <tr>
              <td>{__('Discount', 'minpin')}</td>
              <td data-testid="summary-discount">
                <MoneyDisplay amount={centsToAmount(discount)} currency={currency} />
              </td>
            </tr>
          )}

          {/* Only when it is known: the form cannot tell the tax before the server counts it. */}
          {tax != null && (
            <tr>
              <td>{__('Tax', 'minpin')}</td>
              <td data-testid="summary-tax">
                <MoneyDisplay amount={centsToAmount(taxAmount)} currency={currency} />
              </td>
            </tr>
          )}

          <tr>
            <td>
              <strong>{__('Total', 'minpin')}</strong>
            </td>
            <td data-testid="summary-total">
              {hasUnknownPrices ? (
                <span className="minpin-booking-summary__placeholder" data-testid="summary-placeholder">
                  {lines ? '—' : __('Calculating on save', 'minpin')}
                </span>
              ) : (
                <MoneyDisplay amount={centsToAmount(grandTotal)} currency={currency} />
              )}
            </td>
          </tr>

          {depositDue != null && (
            <tr>
              <td>{__('Deposit due', 'minpin')}</td>
              <td data-testid="summary-deposit">
                <MoneyDisplay amount={depositDue} currency={currency} />
              </td>
            </tr>
          )}
        </tbody>
      </table>

      {/* Warnings list */}
      {warnings && warnings.length > 0 && (
        <ul className="booking-summary__warnings" aria-label={__('Validation issues', 'minpin')} data-testid="summary-warnings">
          {warnings.map((w) => (
            <li key={w.id} className={`booking-summary__warning booking-summary__warning--${w.severity}`}>
              {w.message}
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
