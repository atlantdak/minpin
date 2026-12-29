import { __ } from './i18n.js';
import { validateField } from './validators.js';

/** Any real number has at least this many digits after the country code. */
const MIN_DIGITS = 4;

/** The typed number with the code of the chosen country; '' while nothing is typed. */
export function phoneOf({ phone, phoneCountry }, codes = {}) {
  const typed = (phone || '').trim();
  const code = codes[phoneCountry];
  return typed && code && !typed.startsWith('+') ? `${code} ${typed}` : typed;
}

/** Error text, or null. An empty phone is not an error here: the form asks for it when it has to. */
export function phoneError(customer, codes = {}) {
  const phone = phoneOf(customer, codes);
  const code = codes[customer.phoneCountry];
  if (code && phone.startsWith(code) && phone.slice(code.length).replace(/\D/g, '').length < MIN_DIGITS) {
    return __('Invalid phone number', 'minpin');
  }
  return validateField(phone, { type: 'phone' });
}

/** The country of a number typed or filled in with its code: the present one if it has that code. */
export function countryOf(phone, codes, present) {
  const digits = `+${phone.replace(/\D/g, '')}`;
  if (codes[present] && digits.startsWith(codes[present])) return present;
  let found = '';
  for (const [country, code] of Object.entries(codes)) {
    if (digits.startsWith(code) && code.length > (codes[found] || '').length) found = country;
  }
  return found || present;
}
