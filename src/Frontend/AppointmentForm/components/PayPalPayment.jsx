import { __ } from '../core/i18n.js';
import { useEffect, useRef, useState } from 'preact/hooks';
import { createPaymentFlow } from '../core/payment-flow.js';
import { errorMessage } from '../core/errors.js';
import { PaymentHeading, PaymentOutcome, useServerConfirmation } from './payment-outcome.jsx';
import { Button } from './ui/Button.jsx';
import { Spinner } from './ui/Spinner.jsx';
import appStyles from '../styles/appointment-form.module.css';

const SDK = {
  live: 'https://www.paypal.com/web-sdk/v6/core',
  test: 'https://www.sandbox.paypal.com/web-sdk/v6/core',
};

/** The server answered these before any money could move: the customer may simply try again. */
const NOTHING_TAKEN = ['minpin_payment_not_approved', 'minpin_payment_unavailable', 'minpin_rate_limited'];

let sdkScript = null;

/** Loaded from PayPal's own address and only when the customer can pay with PayPal. */
function loadPayPal(testMode) {
  if (window.paypal?.createInstance) return Promise.resolve(window.paypal);
  sdkScript ??= new Promise((resolve, reject) => {
    const script = document.createElement('script');
    script.async = true;
    script.src = testMode ? SDK.test : SDK.live;
    const fail = () => {
      sdkScript = null;
      script.remove();
      reject(new Error('The PayPal script did not load'));
    };
    script.onload = () => (window.paypal?.createInstance ? resolve(window.paypal) : fail());
    script.onerror = fail;
    document.head.appendChild(script);
  });
  return sdkScript;
}

/**
 * Pays a booking with PayPal. The window only lets the customer approve the payment: the sum
 * comes from the server, the server takes the money, and only its answer counts.
 */
export function PayPalPayment({ apiClient, uid, due, settings, gateway, onDone, onPhase, bare = false, inFull = false, pollDelay = 2000, pollTimes = 20 }) {
  const [phase, setPhase] = useState('loading');
  const [error, setError] = useState(null);
  const [notice, setNotice] = useState(null);
  const [start, setStart] = useState(0);
  const session = useRef(null);
  const order = useRef(null);
  const { alive, waitForServer } = useServerConfirmation({ apiClient, uid, onDone, setPhase, pollDelay, pollTimes });
  useEffect(() => { onPhase?.(phase); }, [phase]);

  useEffect(() => {
    let current = true;
    (async () => {
      try {
        const paypal = await loadPayPal(gateway.test_mode);
        const sdk = await paypal.createInstance({ clientId: gateway.client_id, components: ['paypal-payments'], pageType: 'checkout' });
        const methods = await sdk.findEligibleMethods({ currencyCode: settings?.currency, amount: due?.amount_due });
        if (!current) return;
        if (!methods.isEligible('paypal')) throw new Error('PayPal is not available for this customer');
        session.current = sdk.createPayPalOneTimePaymentSession({
          onApprove: capture,
          onCancel: () => backToChoice(null, __('You closed the PayPal window. Nothing was charged, and your booking is still waiting for payment.', 'minpin')),
          onError: () => backToChoice(__('PayPal could not finish the payment. Please try again.', 'minpin')),
        });
        setPhase('ready');
      } catch {
        if (!current) return;
        setError(__('PayPal is not available right now. Please try again.', 'minpin'));
        setPhase('failed');
      }
    })();
    return () => { current = false; };
  }, [start]);

  function backToChoice(problem, note = null) {
    // The window may report its end after the approval, when the server is already at work.
    if (!alive.current || order.current?.approved) return;
    setError(problem);
    setNotice(note);
    setPhase('ready');
  }

  async function createOrder() {
    const flow = createPaymentFlow(apiClient);
    const { token } = await flow.fetchPaymentToken(uid, 'paypal', inFull);
    const { gateway_intent_id: orderId } = await flow.createPaymentIntent(token, 'paypal');
    order.current.id = orderId;
    return { orderId };
  }

  /** The window has to be opened by the click itself, so nothing is awaited before start(). */
  function handleClick() {
    if (phase !== 'ready') return;
    const attempt = { id: null, approved: false };
    order.current = attempt;
    setError(null);
    setNotice(null);
    setPhase('paying');
    let refusal = null;
    const created = createOrder().catch((err) => {
      refusal = errorMessage(err);
      throw err;
    });
    openWindow(created).catch(() => {
      if (order.current === attempt) backToChoice(refusal || __('The PayPal window could not be opened. Please try again.', 'minpin'));
    });
  }

  /** async: an exception of start() becomes a rejection too. */
  async function openWindow(created) {
    await session.current.start({ presentationMode: 'auto' }, created);
  }

  async function capture() {
    const attempt = order.current;
    attempt.approved = true;
    setPhase('waiting');
    try {
      const { status } = await createPaymentFlow(apiClient).capturePayment(uid, attempt.id);
      if (!alive.current) return;
      if (status === 'failed') {
        attempt.approved = false;
        backToChoice(__('PayPal could not take the payment, and nothing was charged. Please try again or choose another way to pay.', 'minpin'));
        return;
      }
    } catch (err) {
      if (!alive.current) return;
      if (NOTHING_TAKEN.includes(err?.code)) {
        attempt.approved = false;
        backToChoice(__('Nothing was charged. Please try again in a minute.', 'minpin'));
        return;
      }
      // No clear answer: the money may have moved, so ask the server about the booking.
    }
    waitForServer();
  }

  function retry() {
    setError(null);
    setPhase('loading');
    setStart(start + 1);
  }

  if (phase === 'processing' || phase === 'closed') return <PaymentOutcome phase={phase} />;

  const paying = phase === 'paying' || phase === 'waiting';
  return (
    <div aria-busy={paying}>
      {!bare && <PaymentHeading due={due} settings={settings} paying={paying} />}
      {error && <div class={appStyles.error} role="alert">{error}</div>}
      {notice && <p class={appStyles.successMeta} role="status">{notice}</p>}
      {phase === 'loading' && <Spinner center />}
      {phase === 'paying' && <p role="status">{__('Finish the payment in the PayPal window.', 'minpin')}</p>}
      {phase === 'waiting' && <p role="status">{__('Checking your payment…', 'minpin')}</p>}
      {phase === 'failed' && <Button type="button" variant="secondary" onClick={retry}>{__('Try again', 'minpin')}</Button>}
      {phase === 'ready' && <paypal-button type="pay" class={`paypal-gold ${appStyles.paypalButton}`} onClick={handleClick} />}
    </div>
  );
}
