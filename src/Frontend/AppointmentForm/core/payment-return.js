/**
 * Paying on another page and coming back. The address to come back to is built by the server
 * (PaymentReturnUrl.php) and holds only the number of the payment. The uid, which is the key of the
 * booking, stays in this browser: the payment service never learns it.
 */
export const PAYMENT_PARAM = 'minpin_payment';
const keyOf = (id) => `minpin-payment-${id}`;

/** A week: a bank transfer takes days. */
const KEEP_MS = 7 * 24 * 3600 * 1000;

/** Bookings of this page and what has been told about them: uid => { operation, value, services, told }. See form-events.js. */
export const announced = new Map();

/** localStorage, not sessionStorage: banks often bring the customer back in a new tab. */
export function rememberPayment(id, uid) {
  try {
    for (const key of Object.keys(localStorage).filter((name) => name.startsWith(keyOf('')))) {
      if (!(JSON.parse(localStorage.getItem(key))?.until > Date.now())) localStorage.removeItem(key);
    }
    localStorage.setItem(keyOf(id), JSON.stringify({ uid, until: Date.now() + KEEP_MS, announced: announced.get(uid) }));
  } catch { /* Storage is off: the customer gets an email, the page cannot tell the result. */ }
}

/** The next page must know what this one has told. A payment that is over is not written again. */
export function keepAnnounced(uid) {
  try {
    for (const key of Object.keys(localStorage).filter((name) => name.startsWith(keyOf('')))) {
      const kept = JSON.parse(localStorage.getItem(key));
      if (kept?.uid === uid) localStorage.setItem(key, JSON.stringify({ ...kept, announced: announced.get(uid) }));
    }
  } catch { /* nothing was kept */ }
}

/** Written to this step of the browser's history, not to the address: a copied address opens an empty form. */
const LEFT = 'minpinPaymentLeft';

/** The customer goes to another page to pay and may press "Back" there: the form then opens on the payment. */
export function markLeft(id) {
  window.history.replaceState({ ...window.history.state, [LEFT]: String(id) }, '');
}

export function unmarkLeft() {
  if (window.history.state?.[LEFT] === undefined) return;
  const { [LEFT]: _id, ...state } = window.history.state;
  window.history.replaceState(state, '');
}

/**
 * left: the customer has come with "Back" and not from the payment service.
 *
 * @returns {{id: string, uid: string|null, left: boolean}|null} null: nobody has come back; uid null: not known to this browser
 */
export function returnedPayment() {
  const named = new URLSearchParams(window.location.search).get(PAYMENT_PARAM);
  const left = named === null;
  const id = String((left ? window.history.state?.[LEFT] : named) ?? '');
  if (!/^\d{1,20}$/.test(id)) return null;
  let uid = null;
  try {
    const kept = JSON.parse(localStorage.getItem(keyOf(id)));
    uid = kept?.uid;
    if (Array.isArray(kept?.announced?.told) && !announced.has(uid)) announced.set(uid, kept.announced);
  } catch { /* the same as nothing kept */ }
  uid = /^[a-f0-9]{32}$/.test(uid || '') ? uid : null;
  return left && !uid ? null : { id, uid, left };
}

/** The end: a reload shows the empty form again. */
export function forgetPayment(id) {
  try { localStorage.removeItem(keyOf(id)); } catch { /* nothing was kept */ }
  unmarkLeft();
  const url = new URL(window.location.href);
  url.searchParams.delete(PAYMENT_PARAM);
  window.history.replaceState(window.history.state, '', url);
}
