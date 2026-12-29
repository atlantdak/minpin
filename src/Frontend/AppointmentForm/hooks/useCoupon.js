import { __, sprintf } from '../core/i18n.js';
import { useEffect, useRef, useState } from 'preact/hooks';
import { chosenItems } from '../core/cart.js';
import { errorMessage } from '../core/errors.js';

/** With the calendar on the same step, clicking through dates must not use up the server's limit. */
const RECHECK_DELAY_MS = 400;

/** What the server decides a coupon by. The employee is not part of it. */
function visitsOf(cart) {
  return chosenItems(cart).map((item) => ({ serviceId: item.serviceId, date: item.date || null }));
}

/**
 * Whether the coupon was checked for the services and dates chosen now. Only then may its
 * discount be shown or submitted. No date yet: there is nothing new to check it against.
 */
export function isCouponChecked(coupon, cart) {
  const visits = visitsOf(cart);
  return coupon.checkedFor.length === visits.length && visits.every(({ serviceId, date }, i) => (
    coupon.checkedFor[i].serviceId === serviceId && (!date || coupon.checkedFor[i].date === date)));
}

function checkRequest(code, visits) {
  if (visits.length > 1) {
    return { code, visits: visits.map(({ serviceId, date }) => ({ service_id: serviceId, ...(date ? { date } : {}) })) };
  }
  const date = visits[0]?.date;
  return { code, service_ids: visits.map((visit) => visit.serviceId), ...(date ? { date } : {}) };
}

/**
 * The coupon of the form. The server decides whether it covers the visit, so it is checked
 * again when the services or the date change, and taken off when it does not cover them.
 *
 * @param {boolean} needed whether the current step shows or submits the discount. Only then is
 *   a changed visit checked: the server allows few checks a minute, and a customer comparing
 *   dates on the calendar would lose a valid coupon to that limit.
 */
export function useCoupon(apiClient, store, needed) {
  const [notice, setNotice] = useState(null);
  const lastCheck = useRef(0);
  const coupon = store.coupon.value;
  const cart = store.cart.value;
  const checking = coupon !== null && !isCouponChecked(coupon, cart);

  /** Resolves without effect when a later check or a removal has outrun this one. */
  async function check(code) {
    lastCheck.current += 1;
    const mine = lastCheck.current;
    const checkedFor = visitsOf(store.cart.value);
    const outrun = () => mine !== lastCheck.current;
    try {
      const result = await apiClient.post('/coupons/validate', checkRequest(code, checkedFor));
      if (outrun()) return;
      // The answer does not repeat the code; the booking request needs it. If the visit has
      // changed meanwhile, `checkedFor` no longer matches and the effect below checks again.
      store.actions.setCoupon({ code, type: result.discount_type, amount: Number(result.discount), covers: result.covers, checkedFor });
    } catch (err) {
      if (!outrun()) throw err;
    }
  }

  function apply(code) {
    setNotice(null);
    return check(code);
  }

  function remove() {
    lastCheck.current += 1;
    store.actions.setCoupon(null);
  }

  const visit = JSON.stringify(visitsOf(cart));
  useEffect(() => {
    if (!checking || !needed) return undefined;
    const { code } = coupon;
    const timer = setTimeout(() => {
      check(code).catch((err) => {
        // Refused for a visit that is no longer chosen: the next check is already on its way.
        if (JSON.stringify(visitsOf(store.cart.value)) !== visit) return;
        remove();
        setNotice(sprintf(/* translators: 1: coupon code, 2: reason. */ __('Coupon %1$s was removed: %2$s', 'minpin'), code, errorMessage(err)));
      });
    }, RECHECK_DELAY_MS);
    return () => clearTimeout(timer);
  }, [checking, needed, visit, coupon]);

  return { coupon, checking, notice, apply, remove, clearNotice: () => setNotice(null) };
}
