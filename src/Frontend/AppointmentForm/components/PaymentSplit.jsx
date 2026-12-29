import { __ } from '../core/i18n.js';
import { formatPrice } from '../core/price-calculator.js';
import styles from '../styles/payment-split.module.css';

/** What is paid now and what is left for the visit. Nothing when the whole sum is paid now. */
export function PaymentSplit({ now, total, settings, showTotal = false }) {
  const later = parseFloat(total) - parseFloat(now);
  if (!(later > 0)) return null;
  const rows = [
    [__('Pay now', 'minpin'), now],
    [__('Pay at the visit', 'minpin'), later.toFixed(2)],
    ...(showTotal ? [[__('Total', 'minpin'), total]] : []),
  ];
  return (
    <dl class={styles.split}>
      {rows.map(([label, amount]) => (
        <div key={label} class={styles.row}>
          <dt>{label}</dt>
          <dd>{formatPrice(amount, settings)}</dd>
        </div>
      ))}
    </dl>
  );
}
