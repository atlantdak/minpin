/**
 * What the form tells the page about its steps: docs/addons/extension-points.md. Analytics listens,
 * so nothing about the customer gets in, nor the uid, which is the key of the booking.
 */
import { calculateCartTotal } from './price-calculator.js';
import { announced, keepAnnounced } from './payment-return.js';
import { generateUuid } from './uuid.js';

export const FORM_EVENT = 'minpin:form-step';

/** One service as the customer pays for it: the coupon is already taken off. */
function serviceLine(item, i, coupon, services) {
  const quantity = item.capacity || 1;
  const own = coupon && { ...coupon, covers: [coupon.covers?.[i]] };
  return {
    id: item.serviceId,
    name: services.find((s) => s.id === item.serviceId)?.name || '',
    price: Number(calculateCartTotal([item], own)) / quantity,
    quantity,
  };
}

/** @param {{element: Element, currency?: string}} form */
export function createFormEvents({ element, currency = '' }) {
  const told = new Set();

  /** A copy: what a listener does with it must not reach the form. */
  const send = (step, detail) => element.dispatchEvent(new CustomEvent(FORM_EVENT, {
    bubbles: true,
    detail: JSON.parse(JSON.stringify({ step, currency, ...detail })),
  }));

  /** Once in the life of the form for every key. */
  function tell(step, detail = {}, key = '') {
    if (told.has(`${step}:${key}`)) return;
    told.add(`${step}:${key}`);
    send(step, detail);
  }

  /** Once for a booking, whatever page or form of the page it is told from. */
  function tellBooking(uid, step, more = {}) {
    const booking = announced.get(uid);
    if (!booking || booking.told.includes(step)) return;
    booking.told.push(step);
    keepAnnounced(uid);
    const { operation, value, services } = booking;
    send(step, { operation, value, services, ...more });
  }

  return {
    /** One more booking in the same form is told from the start. */
    restart: () => told.clear(),

    shown: (services) => tell('shown', {
      services: services.map(({ id, name, price }) => ({ id, name, price: Number(price) || 0, quantity: 1 })),
    }),

    /** Services and times chosen so far. The same service taken twice counts twice. */
    cart(items, coupon, services) {
      const seen = {};
      items.forEach((item, i) => {
        if (!item.serviceId) return;
        seen[item.serviceId] = (seen[item.serviceId] || 0) + 1;
        const key = `${item.serviceId}:${seen[item.serviceId]}`;
        const line = serviceLine(item, i, coupon, services);
        const detail = { value: line.price * line.quantity, services: [line] };
        tell('service_selected', detail, key);
        if (item.time) tell('time_selected', detail, key);
      });
    },

    detailsStarted: (items, coupon, services, value) => tell('details_started', {
      value: Number(value),
      services: items.flatMap((item, i) => (item.serviceId ? [serviceLine(item, i, coupon, services)] : [])),
    }),

    /** The number of the operation is random: it leads from the event to nothing. */
    booked(booking, items, coupon, services) {
      if (!booking?.uid) return;
      if (!announced.has(booking.uid)) {
        const lines = items.map((item, i) => serviceLine(item, i, coupon, services));
        const total = booking.totals?.total ?? calculateCartTotal(items, coupon);
        announced.set(booking.uid, { operation: booking.operation || generateUuid(), value: Number(total), services: lines, told: [] });
      }
      tellBooking(booking.uid, 'booked', { awaits_payment: booking.payment?.required === true });
    },

    paymentStarted: (uid) => tellBooking(uid, 'payment_started'),
    paid: (uid) => tellBooking(uid, 'paid'),
    paymentFailed: (uid) => tellBooking(uid, 'error', { at: 'payment' }),
    failed: (at) => tell('error', { at }, at),
  };
}
