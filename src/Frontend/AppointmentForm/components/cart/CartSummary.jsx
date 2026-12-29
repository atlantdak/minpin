import { __, sprintf } from '../../core/i18n.js';
import { CartItem } from './CartItem.jsx';
import { PaymentSplit } from '../PaymentSplit.jsx';
import { paysOnline } from '../PaymentStep.jsx';
import { Button } from '../ui/Button.jsx';
import { calculateCart, formatPrice, priceLabel } from '../../core/price-calculator.js';
import { MAX_SERVICES, chosenItems, isComplete, overlappingPair, peopleLabel, peopleRange } from '../../core/cart.js';
import styles from '../../styles/cart.module.css';

/** @param {{ onAdd?: () => void }} props onAdd — only when the site takes several services in one booking */
export function CartSummary({ title = __('Booking Summary', 'minpin'), cart, services, employees = [], locations = [], coupon, settings, onRemoveItem, onEditItem, onAdd }) {
  const serviceOf = (item) => (services || []).find((s) => s.id === item.serviceId);
  const online = paysOnline(settings);
  const nameOf = (item) => {
    if (!item.serviceId) return __('New service', 'minpin');
    return serviceOf(item)?.name || sprintf(/* translators: %d: number of the service. */ __('Service #%d', 'minpin'), item.serviceId);
  };
  const { discount, total, payNow } = calculateCart(chosenItems(cart), coupon, services || []);
  const overlap = overlappingPair(cart);
  return (
    <section class={styles.summary} aria-label={title}>
      <div class={styles.summaryTitle}>{title}</div>
      <ul class={styles.items}>
        {cart.map((item, i) => (
          <CartItem
            key={i} item={item}
            serviceName={nameOf(item)}
            people={peopleRange(serviceOf(item)).max > 1 || item.capacity > 1 ? peopleLabel(serviceOf(item), item.capacity) : null}
            who={employees.find((e) => e.id === (item.employeeId || item.slotEmployeeId))?.name}
            where={locations.find((l) => l.id === (item.locationId || item.slotLocationId))?.name}
            onEdit={onEditItem && item.serviceId ? () => onEditItem(i) : null}
            deposit={online ? serviceOf(item)?.deposit : null}
            settings={settings}
            onRemove={cart.length > 1 ? () => onRemoveItem(i) : null}
          />
        ))}
      </ul>
      {overlap && (
        <p class={styles.note}>
          {sprintf(
            /* translators: 1, 2: names of services. */
            __('“%1$s” and “%2$s” are at the same time with different employees.', 'minpin'),
            nameOf(overlap[0]),
            nameOf(overlap[1]),
          )}
        </p>
      )}
      {coupon && (
        <div class={styles.discount}>
          <span>
            {sprintf(/* translators: %s: coupon code. */ __('Coupon %s', 'minpin'), coupon.code)}
            {coupon.type === 'percentage' ? ` (${coupon.amount}%)` : ''}
          </span>
          <span>{'−'}{formatPrice(discount, settings)}</span>
        </div>
      )}
      <div class={styles.totalRow} aria-live="polite">
        <span>{__('Total', 'minpin')}</span>
        <span>{priceLabel(total, settings)}</span>
      </div>
      {online && <PaymentSplit now={payNow} total={total} settings={settings} />}
      {onAdd && cart.every(isComplete) && (cart.length < MAX_SERVICES
        ? <Button variant="secondary" type="button" className={styles.add} onClick={onAdd}>{__('Add another service', 'minpin')}</Button>
        : <p class={styles.note}>{sprintf(/* translators: %d: always 10. */ __('You can book up to %d services at once.', 'minpin'), MAX_SERVICES)}</p>)}
    </section>
  );
}
