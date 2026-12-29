import { __, sprintf } from '../../core/i18n.js';
import { useEffect, useRef, useState } from 'preact/hooks';
import { errorMessage } from '../../core/errors.js';
import { formatPrice } from '../../core/price-calculator.js';
import { Input } from '../ui/Input.jsx';
import { Button } from '../ui/Button.jsx';
import styles from '../../styles/field-groups.module.css';

/**
 * @param {object} props
 * @param {boolean} [props.checking] the coupon is being checked for a changed visit
 * @param {(code: string) => Promise<void>} props.onApply rejects when the code is refused
 * @param {{current: null | (() => Promise<boolean>|null)}} [props.pending] applies a typed code before the
 *   form goes on; null when there is none. A refused code stops the customer once, with the reason shown.
 */
export function Coupon({ coupon, checking, onApply, onRemove, disabled, settings = {}, pending }) {
  const [code, setCode] = useState('');
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState(null);
  const refused = useRef('');
  useEffect(() => {
    if (!pending) return undefined;
    pending.current = () => (coupon || disabled || !code.trim() || code.trim() === refused.current
      ? null
      : (loading ? Promise.resolve(false) : handleApply()));
    return () => { pending.current = null; };
  });

  async function handleApply() {
    if (!code.trim()) return true;
    setLoading(true);
    setError(null);
    try {
      await onApply(code.trim());
      return true;
    } catch (err) {
      refused.current = code.trim();
      setError(errorMessage(err));
      return false;
    } finally {
      setLoading(false);
    }
  }

  if (coupon) {
    return (
      <div class={styles.group}>
        <h3 class={styles.groupTitle}>{__('Coupon', 'minpin')}</h3>
        <div class={styles.coupon}>
          <span class={styles.couponCode}>{coupon.code}</span>
          {checking
            ? <span>{__('Checking...', 'minpin')}</span>
            : (
              <span class={styles.couponOff}>
                {sprintf(/* translators: %s: discount, like 10%. */ __('%s off', 'minpin'), coupon.type === 'percentage' ? `${coupon.amount}%` : formatPrice(coupon.amount, settings))}
              </span>
            )}
          <Button variant="secondary" type="button" onClick={onRemove}>
            {__('Remove', 'minpin')}
          </Button>
        </div>
      </div>
    );
  }

  return (
    <div class={`${styles.group} ${disabled ? styles.groupDisabled : ''}`}>
      <h3 class={styles.groupTitle}>{__('Coupon', 'minpin')}</h3>
      <div class={styles.couponEntry}>
        <div>
          <Input value={code} onInput={(e) => setCode(e.target.value)} aria-label={__('Coupon', 'minpin')} placeholder={__('Enter coupon code', 'minpin')} error={error} />
        </div>
        <Button variant="secondary" type="button" onClick={handleApply} disabled={loading || !code.trim()}>
          {loading ? __('Checking...', 'minpin') : __('Apply', 'minpin')}
        </Button>
      </div>
    </div>
  );
}
