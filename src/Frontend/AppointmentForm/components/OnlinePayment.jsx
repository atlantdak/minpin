import { __, locale, sprintf } from '../core/i18n.js';
import { useEffect, useRef, useState } from 'preact/hooks';
import { createPaymentFlow } from '../core/payment-flow.js';
import { errorMessage } from '../core/errors.js';
import { formatPrice } from '../core/price-calculator.js';
import { markLeft, PAYMENT_PARAM, rememberPayment, returnedPayment, unmarkLeft } from '../core/payment-return.js';
import { PaymentHeading, PaymentOutcome, useServerConfirmation } from './payment-outcome.jsx';
import { Button } from './ui/Button.jsx';
import { Spinner } from './ui/Spinner.jsx';
import appStyles from '../styles/appointment-form.module.css';

const STRIPE_JS = 'https://js.stripe.com/v3/';

let stripeScript = null;

/** Stripe.js must come from Stripe's own address; it is loaded only when there is something to pay. */
function loadStripe() {
  if (window.Stripe) return Promise.resolve(window.Stripe);
  stripeScript ??= new Promise((resolve, reject) => {
    const script = document.createElement('script');
    script.src = STRIPE_JS;
    script.onload = () => resolve(window.Stripe);
    script.onerror = () => {
      stripeScript = null;
      script.remove();
      reject(new Error('Stripe.js did not load'));
    };
    document.head.appendChild(script);
  });
  return stripeScript;
}

/**
 * Some banks and wallets take the customer to their own page; they come back to this address. Stripe
 * learns it, so it holds only the number of the payment: the uid is the key of the booking.
 */
function returnUrl(paymentId) {
  const url = new URL(window.location.href);
  url.searchParams.set(PAYMENT_PARAM, paymentId);
  return url.toString();
}

/** @returns {{uid: string|null, failed: boolean}|null} the booking the customer has just been paying for */
export function bookingReturnedFromBank() {
  const params = new URLSearchParams(window.location.search);
  const payment = returnedPayment();
  return payment && !payment.left && params.has('payment_intent')
    ? { uid: payment.uid, failed: params.get('redirect_status') === 'failed' }
    : null;
}

/** What Stripe adds to the address opens the payment, and other scripts of the page read the address. */
export function cleanBankAddress() {
  const url = new URL(window.location.href);
  ['payment_intent', 'payment_intent_client_secret', 'redirect_status'].forEach((name) => url.searchParams.delete(name));
  window.history.replaceState(window.history.state, '', url);
}

/**
 * Pays a booking with Stripe. What Stripe.js answers is never taken for a payment: the booking
 * is done when the server, told by Stripe itself, reports it confirmed.
 *
 * bare: PaymentStep shows the heading and the choice above; onPhase tells it what is going on.
 */
export function OnlinePayment({ apiClient, uid, due, settings, onDone, onPhase, bare = false, inFull = false, returned = false, pollDelay = 2000, pollTimes = 20 }) {
  const [phase, setPhase] = useState(returned ? 'waiting' : 'loading');
  const [error, setError] = useState(null);
  const [start, setStart] = useState(0);
  const box = useRef(null);
  const pay = useRef(null);
  const { alive, waitForServer } = useServerConfirmation({ apiClient, uid, onDone, setPhase, pollDelay, pollTimes });
  useEffect(() => { onPhase?.(phase); }, [phase]);

  useEffect(() => {
    if (returned) {
      waitForServer();
      return undefined;
    }
    let element = null;
    let current = true;
    (async () => {
      try {
        const flow = createPaymentFlow(apiClient);
        const { token } = await flow.fetchPaymentToken(uid, 'stripe', inFull);
        const { payment_id: paymentId, gateway_payload: payload } = await flow.createPaymentIntent(token, 'stripe');
        const Stripe = await loadStripe();
        if (!current) return;
        const stripe = Stripe(payload.publishable_key);
        const elements = stripe.elements({ clientSecret: payload.client_secret });
        element = elements.create('payment');
        element.mount(box.current);
        pay.current = () => {
          rememberPayment(paymentId, uid);
          markLeft(paymentId);
          // An answer means that the customer has stayed here.
          return stripe.confirmPayment({
            elements,
            redirect: 'if_required',
            confirmParams: { return_url: returnUrl(paymentId) },
          }).finally(unmarkLeft);
        };
        setPhase('ready');
      } catch (err) {
        if (!current) return;
        setError(errorMessage(err));
        setPhase('failed');
      }
    })();
    return () => { current = false; element?.destroy(); };
  }, [start]);

  async function handleSubmit(event) {
    event.preventDefault();
    setError(null);
    setPhase('paying');
    const result = await pay.current().catch((err) => ({ error: { message: errorMessage(err) } }));
    if (!alive.current) return;
    if (result.error) {
      setError(result.error.message || __('The payment did not go through. Please try again.', 'minpin'));
      setPhase('ready');
      return;
    }
    waitForServer();
  }

  function retry() {
    setError(null);
    setPhase('loading');
    setStart(start + 1);
  }

  if (phase === 'processing' || phase === 'closed') {
    return <PaymentOutcome phase={phase} />;
  }

  const paying = phase === 'paying' || phase === 'waiting';
  return (
    <form onSubmit={handleSubmit} aria-busy={paying}>
      {!bare && <PaymentHeading due={due} settings={settings} paying={paying} />}
      {error && <div class={appStyles.error} role="alert">{error}</div>}
      {phase === 'loading' && <Spinner center />}
      {phase === 'waiting' && <p role="status">{__('Checking your payment…', 'minpin')}</p>}
      <div ref={box} class={appStyles.paymentBox} hidden={phase === 'waiting' || phase === 'failed'} />
      {phase === 'failed' && <Button type="button" variant="secondary" onClick={retry}>{__('Try again', 'minpin')}</Button>}
      {(phase === 'ready' || phase === 'paying') && (
        <Button type="submit" disabled={paying}>
          {paying ? __('Processing…', 'minpin') : sprintf(/* translators: %s: amount. */ __('Pay %s', 'minpin'), formatPrice(due?.amount_due, settings))}
        </Button>
      )}
    </form>
  );
}
