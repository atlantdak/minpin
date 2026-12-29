import { __ } from '../../core/i18n.js';
import { CartSummary } from '../cart/CartSummary.jsx';
import styles from '../../styles/field-groups.module.css';

export function Confirmation({ cart, services, employees, locations, showsCart = true, coupon, customer, settings, onRemoveItem, onEditItem, onAdd, disabled }) {
  return (
    <div class={`${styles.group} ${disabled ? styles.groupDisabled : ''}`}>
      <h3 class={styles.groupTitle}>{__('Review & Confirm', 'minpin')}</h3>
      {showsCart && <CartSummary
        cart={cart} services={services} employees={employees} locations={locations} coupon={coupon}
        settings={settings} onRemoveItem={onRemoveItem} onEditItem={onEditItem} onAdd={onAdd}
      />}
      <div class={styles.customer}>
        <p><strong>{customer.name}</strong></p>
        <p>{customer.email}</p>
        {customer.phone && <p>{customer.phone}</p>}
        {customer.notes && <p>{customer.notes}</p>}
      </div>
    </div>
  );
}
