import { __, sprintf } from '../core/i18n.js';
import { useEffect, useRef } from 'preact/hooks';
import { formatTime } from '../core/time.js';
import { PaymentSplit } from './PaymentSplit.jsx';
import appStyles from '../styles/appointment-form.module.css';

const CLOSED = ['cancelled', 'failed', 'refunded', 'no-show'];

/**
 * Waits until the server reports the booking paid. What the gateway's script says in the browser
 * is never taken for a payment.
 *
 * onFailed(booking): the last attempt did not go through and the customer may pay again. Without it
 * the wait goes on.
 * left: the customer came back without finishing, so there is no answer to wait for.
 *
 * @returns {{alive: {current: boolean}, waitForServer: () => Promise<void>}}
 */
export function useServerConfirmation({ apiClient, uid, onDone, onFailed, left = false, setPhase, pollDelay, pollTimes }) {
  const alive = useRef(true);
  useEffect(() => () => { alive.current = false; }, []);

  async function waitForServer() {
    setPhase('waiting');
    for (let i = 0; i < pollTimes && alive.current; i++) {
      const booking = await apiClient.get(`/bookings/public/${uid}`).catch(() => null);
      if (!alive.current) return;
      if (booking && CLOSED.includes(booking.status)) {
        setPhase('closed');
        return;
      }
      if (booking && !booking.payment?.required) {
        onDone(booking.status);
        return;
      }
      if (booking && onFailed && (left || booking.payment.failed)) {
        onFailed(booking);
        return;
      }
      await new Promise((resolve) => { setTimeout(resolve, pollDelay); });
    }
    if (alive.current) setPhase('processing');
  }

  return { alive, waitForServer };
}

/** The end of the road without a confirmation: phase "closed" or "processing". */
export function PaymentOutcome({ phase }) {
  return (
    <div role="status">
      <div class={appStyles.successTitle}>{phase === 'closed' ? __('Booking no longer active', 'minpin') : __('Checking your payment', 'minpin')}</div>
      <p class={appStyles.successMeta}>
        {phase === 'closed'
          ? __('This booking is no longer active. If you have paid, please contact us and we will sort it out.', 'minpin')
          : __('Your payment is still being processed. We’ll email you once the booking is confirmed. Please don’t pay again.', 'minpin')}
      </p>
    </div>
  );
}

/** due — the payment of the booking, with its total: a deposit leaves a part for the visit. */
export function PaymentHeading({ due, paying, settings }) {
  return (
    <>
      <div class={appStyles.successTitle}>{__('Pay for your booking', 'minpin')}</div>
      {due?.due_gmt && !paying && (
        <p class={appStyles.successMeta}>
          {sprintf(
            /* translators: %s: time, like 14:30. */
            __('We are holding your time until %s.', 'minpin'),
            formatTime(new Date(due.due_gmt).toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }), settings),
          )}
        </p>
      )}
      {due?.total && <PaymentSplit now={due.amount_due} total={due.total} settings={settings} showTotal />}
    </>
  );
}
