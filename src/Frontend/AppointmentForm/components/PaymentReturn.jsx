import { __ } from '../core/i18n.js';
import { useEffect, useState } from 'preact/hooks';
import { forgetPayment } from '../core/payment-return.js';
import { PaymentStep, payableGateways } from './PaymentStep.jsx';
import { PaymentOutcome, useServerConfirmation } from './payment-outcome.jsx';
import appStyles from '../styles/appointment-form.module.css';

/**
 * The customer has come back from the page of a payment service, or with "Back" (payment.left) before
 * the end. The address says only which payment it was; what has become of it, the server is asked.
 */
export function PaymentReturn({ apiClient, payment, settings, onDone, events, pollDelay = 2000, pollTimes = 20 }) {
  const { id, uid, left } = payment;
  const [phase, setPhase] = useState('waiting');
  const [unpaid, setUnpaid] = useState(null);
  const done = (...result) => { forgetPayment(id); onDone(...result); };
  const { waitForServer } = useServerConfirmation({ apiClient, uid, onDone: done, onFailed: setUnpaid, left, setPhase, pollDelay, pollTimes });
  useEffect(() => { if (uid) waitForServer(); }, []);
  useEffect(() => {
    if (phase === 'closed' || unpaid) events?.paymentFailed(uid);
    if (phase === 'closed') forgetPayment(id);
  }, [phase, unpaid]);

  if (!uid) {
    return (
      <div role="status">
        <div class={appStyles.successTitle}>{__('Checking your payment', 'minpin')}</div>
        <p class={appStyles.successMeta}>{__('We cannot show your payment in this browser. We’ll email you once the booking is confirmed. Please don’t pay again.', 'minpin')}</p>
      </div>
    );
  }
  if (unpaid) {
    return (
      <>
        {left && !unpaid.payment.failed
          ? <p class={appStyles.successMeta} role="status">{__('You have not finished paying. If you have already paid, please don’t pay again: we’ll email you once the booking is confirmed.', 'minpin')}</p>
          : <div class={appStyles.error} role="alert">{__('The payment did not go through. Please try again.', 'minpin')}</div>}
        {payableGateways(settings).length > 0 && (
          <PaymentStep apiClient={apiClient} uid={uid} due={{ ...unpaid.payment, total: unpaid.totals?.total }} settings={settings} onDone={done} events={events} />
        )}
      </>
    );
  }
  if (phase === 'processing' || phase === 'closed') return <PaymentOutcome phase={phase} />;

  return <p role="status">{__('Checking your payment…', 'minpin')}</p>;
}
