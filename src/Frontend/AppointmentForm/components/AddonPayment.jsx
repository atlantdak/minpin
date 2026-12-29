import { __, locale } from '../core/i18n.js';
import { useEffect, useRef, useState } from 'preact/hooks';
import { forgetScript, loadScript } from '../core/load-script.js';
import { createPaymentFlow } from '../core/payment-flow.js';
import { errorMessage } from '../core/errors.js';
import { markLeft, rememberPayment } from '../core/payment-return.js';
import { PaymentHeading, PaymentOutcome, useServerConfirmation } from './payment-outcome.jsx';
import { Button } from './ui/Button.jsx';
import { Spinner } from './ui/Spinner.jsx';
import appStyles from '../styles/appointment-form.module.css';

/** The server answered these before any money could move: the customer may simply try again. */
const NOTHING_TAKEN = ['minpin_payment_not_approved', 'minpin_payment_unavailable', 'minpin_rate_limited'];

/** A code was sent and no clear refusal came back: the money may have been taken. */
const mayBeTaken = (err) => err?.data?.outcome_unknown
  ?? (!err?.status || err.status >= 500 || ['minpin_idempotency_in_progress', 'minpin_payment_in_progress'].includes(err.code));

/** Where the scripts of add-ons put themselves, before or after this form: gateway id => function. */
const registered = (id) => {
  const all = window.minpinPaymentGateways;
  return all && Object.hasOwn(all, id) && typeof all[id] === 'function' ? all[id] : null;
};

/** The address comes from the gateway's PHP code (GivesFormScript), printed with the form's settings. */
async function loadGateway({ id, script_url: url }, timeout) {
  if (registered(id)) return registered(id);
  await loadScript(url, timeout);
  if (registered(id)) return registered(id);
  forgetScript(url);
  throw new Error('The script did not register the payment method');
}

/**
 * Pays a booking with a gateway of an add-on. The add-on draws into a box and says when the customer
 * has finished; whether the booking is paid is asked from the server only.
 * The contract: docs/addons/payment-gateways.md.
 */
export function AddonPayment({ apiClient, uid, due, settings, gateway, customer = {}, onDone, onPhase, bare = false, inFull = false, pollDelay = 2000, pollTimes = 20, patience = 20000 }) {
  const [phase, setPhase] = useState('loading');
  const [error, setError] = useState(null);
  const [start, setStart] = useState(0);
  const box = useRef(null);
  const { waitForServer } = useServerConfirmation({ apiClient, uid, onDone, setPhase, pollDelay, pollTimes });
  useEffect(() => { onPhase?.(phase); }, [phase]);

  useEffect(() => {
    let current = true;
    let finished = false;
    let started = null;
    let undo = null;
    const cleanup = () => {
      try { undo?.(); } catch (err) { console.error(err); }
      undo = null;
    };
    const flow = createPaymentFlow(apiClient);
    // Once the server is at work, or the box is gone, the add-on changes nothing here.
    const say = (next, problem = null) => {
      if (!current || finished) return;
      setError(problem);
      setPhase(next);
    };
    const finish = () => {
      if (!current || finished) return;
      finished = true;
      setError(null);
      waitForServer();
    };
    const { script_url: _address, ...data } = gateway;
    const payment = {
      gateway: data,
      uid,
      amount: due?.amount_due,
      currency: settings?.currency,
      locale,
      customer: { name: customer.name || '', email: customer.email || '', phone: customer.phone || '' },
      async start(code) {
        let sent = false;
        try {
          const { token } = await flow.fetchPaymentToken(uid, gateway.id, inFull);
          sent = code !== undefined;
          const intent = await flow.createPaymentIntent(token, gateway.id, {
            ...(sent ? { payment_code: code } : {}),
            return_page: window.location.href,
          });
          started = intent.payment_id;
          return { intentId: intent.gateway_intent_id, data: intent.gateway_payload };
        } catch (err) {
          if (sent && mayBeTaken(err)) finish();
          throw new Error(errorMessage(err), { cause: err }); // a text for the customer
        }
      },
      busy: () => say('paying'),
      ready: (message) => say('ready', typeof message === 'string' ? message : null),
      finish,
      leave(address) {
        if (!current || finished) return;
        const url = new URL(address, window.location.href);
        if (url.protocol !== 'https:' && url.origin !== window.location.origin) throw new Error('The address to pay at must be https');
        rememberPayment(started, uid);
        markLeft(started);
        say('paying');
        const link = document.createElement('a');
        link.href = url.href;
        link.rel = 'noreferrer'; // the address of this page may hold a key of a booking
        document.body.append(link);
        link.click();
        link.remove();
      },
      async capture(intentId) {
        if (!current || finished) return;
        finished = true;
        setError(null);
        setPhase('waiting');
        let refusal = null;
        try {
          const { status } = await flow.capturePayment(uid, intentId);
          if (status === 'failed') refusal = __('The payment did not go through. Please try again.', 'minpin');
        } catch (err) {
          if (NOTHING_TAKEN.includes(err?.code)) refusal = __('Nothing was charged. Please try again in a minute.', 'minpin');
          // Any other answer is not clear: the money may have moved, so ask the server about the booking.
        }
        finished = false;
        if (refusal) say('ready', refusal);
        else finish();
      },
    };
    // The "Back" button of the browser may show this page as it was left.
    const comeBack = (event) => { if (event.persisted) say('ready'); };
    window.addEventListener('pageshow', comeBack);
    const element = document.createElement('div');
    (async () => {
      let timer = null;
      try {
        const mount = await loadGateway(gateway, patience);
        if (!current) return;
        box.current.replaceChildren(element);
        const mounted = Promise.resolve(mount(element, payment)).then((result) => {
          undo = typeof result === 'function' ? result : null;
          if (!current) cleanup();
        });
        const late = new Promise((_, reject) => { timer = setTimeout(() => reject(new Error('The payment method is not ready in time')), patience); });
        await Promise.race([mounted, late]);
        if (current) setPhase((now) => (now === 'loading' ? 'ready' : now));
      } catch (err) {
        if (!current) return;
        console.error(`MinPin: the payment method "${gateway.id}" cannot be shown.`, err);
        say('failed', __('This way to pay is not available right now. Please try again or choose another way to pay.', 'minpin'));
        current = false;
        cleanup();
      } finally {
        clearTimeout(timer);
      }
    })();
    return () => {
      current = false;
      window.removeEventListener('pageshow', comeBack);
      cleanup();
      element.remove();
    };
  }, [start]);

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
      {phase === 'loading' && <Spinner center />}
      {phase === 'waiting' && <p role="status">{__('Checking your payment…', 'minpin')}</p>}
      <div ref={box} class={appStyles.paymentBox} hidden={phase === 'waiting' || phase === 'failed'} />
      {phase === 'failed' && <Button type="button" variant="secondary" onClick={retry}>{__('Try again', 'minpin')}</Button>}
    </div>
  );
}
