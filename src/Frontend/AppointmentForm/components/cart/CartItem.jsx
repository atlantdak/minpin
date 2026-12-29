import { __, sprintf, locale } from '../../core/i18n.js';
import { timeLabel } from '../../core/time.js';
import { depositLabel, priceLabel, visitPrice } from '../../core/price-calculator.js';
import { Icon } from '../ui/Icon.jsx';
import styles from '../../styles/cart.module.css';

// The stored date is a day without a time zone.
const day = new Intl.DateTimeFormat(locale, { dateStyle: 'long', timeZone: 'UTC' });

/** "21 September 2026 at 10:00", or what is still to choose. */
export function whenOf(item, settings) {
  if (!item.serviceId) return __('Choose a service', 'minpin');
  if (!item.date || !item.time) return __('Choose a time', 'minpin');
  return sprintf(/* translators: 1: date, 2: time. */ __('%1$s at %2$s', 'minpin'), day.format(new Date(`${item.date}T00:00:00Z`)), timeLabel(item.time, item.endTime, settings));
}

export function CartItem({ item, serviceName, deposit, people, who, where, settings, onEdit, onRemove }) {
  return (
    <li class={styles.item}>
      <div class={styles.itemInfo}>
        <div class={styles.itemName}>{serviceName}</div>
        <div class={styles.itemMeta}>
          {whenOf(item, settings)}
        </div>
        {who && <div class={styles.itemMeta}>{who}</div>}
        {where && <div class={styles.itemMeta}>{where}</div>}
        {people && <div class={styles.itemMeta}>{people}</div>}
        {deposit && <div class={styles.itemMeta}>{depositLabel(deposit, settings)}</div>}
        {onEdit && <button class={styles.itemEdit} onClick={onEdit} type="button" aria-label={sprintf(/* translators: %s: name of the service. */ __('Edit “%s”', 'minpin'), serviceName)}>{__('Edit', 'minpin')}</button>}
      </div>
      {item.serviceId && <div class={styles.itemPrice}>{priceLabel(visitPrice(item), settings)}</div>}
      {onRemove && (
        <button class={styles.itemRemove} onClick={onRemove} type="button" aria-label={sprintf(/* translators: %s: name of the service. */ __('Remove “%s”', 'minpin'), serviceName)}><Icon name="close" size={16} /></button>
      )}
    </li>
  );
}
