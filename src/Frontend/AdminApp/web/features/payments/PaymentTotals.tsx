// What came in and went back over the period, each currency on its own line.
import React from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import { MoneyDisplay } from '@web/components/ui/MoneyDisplay';
import type { PaymentTotals as Totals } from '@core/schemas/paymentList.schema';

interface Props {
  totals: Totals[] | undefined;
  /** Shown with zeros when the period has no money. */
  siteCurrency: string;
  /** "This month", the name of the period. */
  period: string;
  isError: boolean;
}

export function PaymentTotals({ totals, siteCurrency, period, isError }: Props) {
  if (isError) {
    return <p role="alert" className="pay-totals pay-totals__error">{__('The totals could not be loaded.', 'minpin')}</p>;
  }
  const rows = totals && totals.length > 0
    ? totals
    : [{ currency: siteCurrency, received: '0.00', refunded: '0.00', net: '0.00', payments: 0, refunds: 0 }];

  return (
    <section className="pay-totals" aria-labelledby="pay-totals-title" aria-busy={totals === undefined}>
      <h2 id="pay-totals-title" className="pay-totals__title">{sprintf(/* translators: %s: name of a period, e.g. "This month". */ __('Totals: %s', 'minpin'), period)}</h2>
      {rows.map((row) => {
        const cell = (label: string, amount: string, note: string, name: string) => (
          <div className={`pay-totals__cell pay-totals__cell--${name}`}>
            <dt>{label}</dt>
            <dd>
              {totals === undefined
                ? <span className="sk-block pay-totals__sk" aria-hidden="true" />
                : <strong><MoneyDisplay amount={amount} currency={row.currency} /></strong>}
              <span className="pay-totals__note">{totals === undefined ? '' : note}</span>
            </dd>
          </div>
        );
        return (
          <div key={row.currency} className="pay-totals__row">
            {rows.length > 1 && <h3 className="pay-totals__currency">{row.currency}</h3>}
            <dl className="pay-totals__cells">
              {cell(__('Received', 'minpin'), row.received, sprintf(_n('%d payment', '%d payments', row.payments, 'minpin'), row.payments), 'in')}
              {cell(__('Refunds', 'minpin'), row.refunded, sprintf(_n('%d refund', '%d refunds', row.refunds, 'minpin'), row.refunds), 'out')}
              {cell(__('Net', 'minpin'), row.net, __('After refunds', 'minpin'), 'net')}
            </dl>
          </div>
        );
      })}
    </section>
  );
}
