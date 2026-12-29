import { __, sprintf } from '../core/i18n.js';
import { useEffect, useRef, useState } from 'preact/hooks';
import { createPaymentFlow } from '../core/payment-flow.js';
import { errorMessage } from '../core/errors.js';
import { formatPrice } from '../core/price-calculator.js';
import { Button } from './ui/Button.jsx';
import appStyles from '../styles/appointment-form.module.css';

/**
 * Paying on site or by bank transfer: nothing is charged here, the booking waits for staff (OfflineGateway).
 *
 * @param {boolean} [props.isOnlyWay] there is nothing to choose or pay, so "Book now" was the last press:
 *   a customer who does not see the second button would lose the booking when its time to pay is over
 */
export function OfflinePayment({ apiClient, uid, due, settings, gateway, inFull = false, isOnlyWay = false, onDone, onPhase }) {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState(null);
  const alive = useRef(true);
  useEffect(() => () => { alive.current = false; }, []);
  useEffect(() => { onPhase?.(busy ? 'paying' : 'ready'); }, [busy]);
  useEffect(() => { if (isOnlyWay) finish(); }, []);

  async function finish() {
    if (busy) return;
    setBusy(true);
    setError(null);
    try {
      const flow = createPaymentFlow(apiClient);
      const { token } = await flow.fetchPaymentToken(uid, gateway.id, inFull);
      const { gateway_payload: payload } = await flow.createPaymentIntent(token, gateway.id);
      if (alive.current) onDone('on-hold', { instructions: payload?.instructions || '', amount: due?.amount_due });
    } catch (err) {
      // The answer may have been lost on the way: the booking knows.
      const booking = await apiClient.get(`/bookings/public/${uid}`).catch(() => null);
      if (!alive.current) return;
      if (booking?.status === 'on-hold') {
        onDone('on-hold', { instructions: '' });
        return;
      }
      setError(errorMessage(err));
      setBusy(false);
    }
  }

  return (
    <div aria-busy={busy}>
      {gateway.description && <p class={appStyles.payText}>{gateway.description}</p>}
      <p class={appStyles.payText}>
        {sprintf(/* translators: %s: amount. */ __('To pay: %s. Nothing is charged now.', 'minpin'), formatPrice(due?.amount_due, settings))}
      </p>
      {error && <div class={appStyles.error} role="alert">{error}</div>}
      <Button type="button" onClick={finish} disabled={busy}>{busy ? __('Processing…', 'minpin') : __('Finish booking', 'minpin')}</Button>
    </div>
  );
}
