import React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import type { CustomerEntity } from '@core/schemas/customer.schema';

interface Props {
  /**
   * The matched customer from a POST /customers 200 response.
   * When undefined the banner is hidden — the parent drives visibility.
   * Set by BookingNewView when InlineCreatePopover's onCreate fires with status=200.
   */
  customer?: CustomerEntity;
  onDismiss: () => void;
}

/**
 * Informational banner shown when POST /customers returns 200 (existing record matched).
 *
 * Controlled entirely by the parent — renders null when `customer` is undefined.
 */
export function CustomerMatchBanner({ customer, onDismiss }: Props) {
  if (!customer) return null;

  return (
    <div className="minpin-match-banner" role="status" aria-live="polite">
      <p>
        {sprintf(/* translators: %s: customer name. */ __('This customer is already on your list: %s. The booking goes to them.', 'minpin'), customer.name)}
      </p>
      <button type="button" className="btn btn--subtle" onClick={onDismiss}>
        {__('Dismiss', 'minpin')}
      </button>
    </div>
  );
}
