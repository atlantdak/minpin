import { __ } from '../../core/i18n.js';
import styles from '../../styles/field-groups.module.css';

/** Says when the booking is paid; the payment itself comes after the booking is made (PaymentStep). */
export function Payment({ gateways }) {
  let text = __('Payment will be collected at the time of your appointment.', 'minpin');
  if (gateways.length > 0) {
    text = gateways.some(({ offline }) => offline)
      ? __('You will choose how to pay right after you submit the booking.', 'minpin')
      : __('You will pay online right after you submit the booking.', 'minpin');
  }

  return (
    <div class={styles.group}>
      <h3 class={styles.groupTitle}>{__('Payment', 'minpin')}</h3>
      <p class={styles.note}>{text}</p>
    </div>
  );
}
