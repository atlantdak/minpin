import { __, sprintf } from '../core/i18n.js';
import { useRef, useState } from 'preact/hooks';
import { formatPrice } from '../core/price-calculator.js';
import { AddonPayment } from './AddonPayment.jsx';
import { OfflinePayment } from './OfflinePayment.jsx';
import { OnlinePayment } from './OnlinePayment.jsx';
import { PayPalPayment } from './PayPalPayment.jsx';
import { PaymentHeading } from './payment-outcome.jsx';
import { Button } from './ui/Button.jsx';
import appStyles from '../styles/appointment-form.module.css';

/**
 * How the gateways of MinPin are paid with; a new one needs only its line here. A component loads the
 * gateway's script itself when it appears, that is, when the customer has chosen it.
 */
const COMPONENTS = { stripe: OnlinePayment, paypal: PayPalPayment };

/** Gateways of add-ons bring a script; null: this form cannot show the gateway. */
function componentOf(gateway) {
  if (Object.hasOwn(COMPONENTS, gateway.id)) return COMPONENTS[gateway.id];
  if (gateway.offline) return OfflinePayment;
  return gateway.script_url ? AddonPayment : null;
}

/** Money may be moving, or it is over: too late to choose another way. */
const LOCKED = ['paying', 'waiting', 'processing', 'closed'];

/** The customer has pressed "Pay"; an add-on may go straight to waiting for the server. */
const STARTED = ['paying', 'waiting'];

/** Gateways this form can show. */
export function payableGateways(settings) {
  return (settings?.public_gateways || []).filter(componentOf);
}

/** Paid on site is always the whole price: a deposit is for paying now (PublicUidController). */
const ON_SITE = 'pay_on_site';

/** Whether a booking made here is paid online before it is confirmed (PublicBookingStatusPolicy). */
export function paysOnline(settings) {
  return settings?.confirmation_mode === 'payment' && payableGateways(settings).length > 0;
}

/**
 * The payment of a booking. With several gateways the customer chooses one; the form of a gateway
 * chosen before is only hidden, so coming back continues the same payment.
 *
 * With a deposit the customer first says how much to pay: a gateway may start the payment as soon as
 * its form appears, and its sum does not change after that.
 *
 * events — core/form-events.js.
 */
export function PaymentStep({ settings, due, events, ...props }) {
  const gateways = payableGateways(settings);
  const [chosen, setChosen] = useState(gateways[0].id);
  const [opened, setOpened] = useState([gateways[0].id]);
  const [phases, setPhases] = useState({});
  const [inFull, setInFull] = useState(false);
  const [amountChosen, setAmountChosen] = useState(!(parseFloat(due?.total) > parseFloat(due?.amount_due)));
  const last = useRef({});

  function handlePhase({ id, offline }, next) {
    const wasPaying = STARTED.includes(last.current[id]);
    last.current[id] = next;
    if (!offline) {
      if (STARTED.includes(next)) events?.paymentStarted(props.uid);
      if (next === 'failed' || next === 'closed' || (next === 'ready' && wasPaying)) events?.paymentFailed(props.uid);
    }
    setPhases((all) => ({ ...all, [id]: next }));
  }

  const phase = phases[chosen];
  const over = phase === 'processing' || phase === 'closed';
  const locked = LOCKED.includes(phase);
  const asksAmount = !amountChosen && chosen !== ON_SITE;
  const dueFor = (id) => (inFull || id === ON_SITE ? { ...due, amount_due: due?.total ?? due?.amount_due } : due);

  function choose(id) {
    setChosen(id);
    setOpened((ids) => (ids.includes(id) ? ids : [...ids, id]));
  }

  const option = (name, value, checked, onChange, label) => (
    <label key={value} class={appStyles.payOption}>
      <input type="radio" name={name} value={value} checked={checked} onChange={onChange} />
      <span>{label}</span>
    </label>
  );

  return (
    <div>
      {!over && <PaymentHeading due={asksAmount ? { ...due, total: null } : dueFor(chosen)} settings={settings} paying={locked} />}
      {!over && gateways.length > 1 && (
        <fieldset class={appStyles.payChoice} disabled={locked}>
          <legend>{__('How would you like to pay?', 'minpin')}</legend>
          {gateways.map(({ id, name }) => option('minpin-pay-with', id, id === chosen, () => choose(id), name))}
        </fieldset>
      )}
      {asksAmount && (
        <fieldset class={appStyles.payChoice} disabled={locked}>
          <legend>{__('How much would you like to pay now?', 'minpin')}</legend>
          {option('minpin-pay-part', 'deposit', !inFull, () => setInFull(false), sprintf(/* translators: %s: amount. */ __('Deposit: %s, the rest at the visit', 'minpin'), formatPrice(due.amount_due, settings)))}
          {option('minpin-pay-part', 'full', inFull, () => setInFull(true), sprintf(/* translators: %s: amount. */ __('The whole price: %s', 'minpin'), formatPrice(due.total, settings)))}
        </fieldset>
      )}
      {asksAmount && !gateways.find(({ id }) => id === chosen).offline && (
        <Button type="button" onClick={() => setAmountChosen(true)}>{__('Continue', 'minpin')}</Button>
      )}
      {gateways.filter(({ id, offline }) => opened.includes(id) && (amountChosen || offline)).map((gateway) => {
        const Gateway = componentOf(gateway);
        return (
          <div key={gateway.id} hidden={gateway.id !== chosen}>
            <Gateway
              {...props}
              bare
              settings={settings}
              due={dueFor(gateway.id)}
              inFull={inFull}
              gateway={gateway}
              isOnlyWay={gateways.length === 1 && amountChosen}
              onPhase={(next) => handlePhase(gateway, next)}
            />
          </div>
        );
      })}
    </div>
  );
}
