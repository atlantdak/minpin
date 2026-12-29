import { __, sprintf } from './i18n.js';
const CURRENCY_SYMBOLS = {
  USD: '$', EUR: '\u20ac', GBP: '\u00a3', RUB: '\u20bd', UAH: '\u20b4',
  JPY: '\u00a5', CNY: '\u00a5', KRW: '\u20a9', INR: '\u20b9', BRL: 'R$',
};

/** Cents of a visit: for everyone in it, or one price for the whole group. */
const visitCents = (item) => Math.round(parseFloat(item.price || '0') * 100) * (item.perPerson === false ? 1 : item.capacity || 1);

/** The price of a visit before discounts; null while its service is not chosen. */
export function visitPrice(item) {
  return item.price == null ? null : (visitCents(item) / 100).toFixed(2);
}

/**
 * Money of the booking, counted as PriceCalculator does on the server: a percentage is taken
 * off every service the coupon covers, a fixed amount once off all of them, never below zero, and
 * cents are cut, not rounded.
 *
 * @param {object[]} items
 * @param {{type: string, amount: number, covers?: boolean[]}|null} coupon covers — one answer per item
 * @param {object[]} [services] the catalogue, for the deposits
 * @returns {{discount: string, total: string, payNow: string}} payNow — what an online payment takes,
 *   as BookingPayability::required(): the deposit of a service that has one, the whole price of the others
 */
export function calculateCart(items, coupon, services = []) {
  let discount = 0;
  let total = 0;
  let payNow = 0;
  let left = coupon?.type === 'fixed' ? Math.round(coupon.amount * 100) : 0;
  items.forEach((item, i) => {
    const price = visitCents(item);
    let off = 0;
    if (coupon && coupon.covers?.[i] !== false) {
      if (coupon.type === 'percentage') off = Math.floor((price * coupon.amount) / 100 + 1e-6);
      else if (coupon.type === 'fixed') off = Math.min(price, left);
    }
    left -= off;
    discount += off;
    total += price - off;
    payNow += depositOf(services.find((s) => s.id === item.serviceId)?.deposit, price - off) || price - off;
  });
  return { discount: (discount / 100).toFixed(2), total: (total / 100).toFixed(2), payNow: (payNow / 100).toFixed(2) };
}

/** Cents of the deposit for a price in cents. As in PriceCalculator, it never exceeds the price. */
function depositOf(deposit, price) {
  if (!deposit) return 0;
  const amount = parseFloat(deposit.amount);
  return deposit.type === 'percentage'
    ? Math.floor((price * amount) / 100 + 1e-6)
    : Math.min(price, Math.round(amount * 100));
}

export function calculateCartTotal(items, coupon) {
  return calculateCart(items, coupon).total;
}

/** "Deposit 30%" or "Deposit $20.00". */
export function depositLabel(deposit, settings) {
  return sprintf(
    /* translators: %s: 30% or $20.00. */
    __('Deposit %s', 'minpin'),
    deposit.type === 'percentage' ? `${parseFloat(deposit.amount)}%` : formatPrice(deposit.amount, settings),
  );
}

/** A price for the customer to read: nothing to pay is "Free". */
export function priceLabel(amount, settings) {
  const number = parseFloat(amount);
  if (Number.isNaN(number)) return '\u2014';
  return number === 0 ? __('Free', 'minpin') : formatPrice(amount, settings);
}

/**
 * Format an amount the way the site's currency settings describe it.
 *
 * Mirrors `applyPosition` in the admin bundle (`core/format/money.ts`): the
 * stored positions are before / after / before_with_space / after_with_space.
 * An empty thousands separator is kept (no grouping), and a space separator is
 * printed as a non-breaking space so "1 234,50" never wraps mid-number.
 */
export function formatPrice(amount, settings) {
  const num = parseFloat(amount);
  const decimals = settings.number_of_decimals ?? 2;
  const decSep = settings.decimal_separator ?? '.';
  const rawThousSep = settings.thousand_separator ?? ',';
  const thousSep = rawThousSep === ' ' ? '\u00a0' : rawThousSep;
  const symbol = settings.currency_symbol || CURRENCY_SYMBOLS[settings.currency] || settings.currency;
  const [intPart, decPart] = num.toFixed(decimals).split('.');
  const formatted = intPart.replace(/\B(?=(\d{3})+(?!\d))/g, thousSep)
    + (decimals > 0 ? decSep + decPart : '');
  switch (settings.currency_position) {
    case 'after':
      return `${formatted}${symbol}`;
    case 'before_with_space':
      return `${symbol} ${formatted}`;
    case 'after_with_space':
      return `${formatted} ${symbol}`;
    case 'before':
    default:
      return `${symbol}${formatted}`;
  }
}
