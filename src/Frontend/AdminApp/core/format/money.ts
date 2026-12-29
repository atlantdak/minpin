/**
 * Pure money formatter mirroring the PHP PriceCalculationHelper (Slice 1 shared
 * data foundation). Applies the admin's *configured* symbol/position/separators/
 * decimals rather than guessing from a browser locale, so the admin renders money
 * exactly as configured. Used by MoneyDisplay and entity lists.
 */
export interface MoneyFormatOptions {
  /** Currency symbol, e.g. '€'. Omit/empty -> number only. */
  symbol?: string;
  /** before | after | before_with_space | after_with_space (matches PHP). */
  position?: string;
  /** Fraction digits (default 2). */
  decimals?: number;
  /** Decimal separator (default '.'). */
  decimalSeparator?: string;
  /** Thousands separator (default ','). */
  thousandSeparator?: string;
}

const SPACE = ' ';
/** A stored space thousands separator prints as a no-break space: "1 234,50" never wraps. */
const NO_BREAK_SPACE = '\u00a0';

export function formatMoney(amount: string | number, opts: MoneyFormatOptions = {}): string {
  const {
    symbol = '',
    position = 'before',
    decimals = 2,
    decimalSeparator = '.',
    thousandSeparator = ',',
  } = opts;

  const raw = typeof amount === 'number' ? amount : Number(amount);
  const value = Number.isFinite(raw) ? raw : 0;
  const digits = Math.max(0, Math.trunc(decimals));

  const fixed = Math.abs(value).toFixed(digits);
  const [intPart, decPart] = fixed.split('.');
  const groupSeparator = thousandSeparator === SPACE ? NO_BREAK_SPACE : thousandSeparator;
  const grouped = intPart.replace(/\B(?=(\d{3})+(?!\d))/g, groupSeparator);
  const numberStr = digits > 0 && decPart !== undefined
    ? grouped + decimalSeparator + decPart
    : grouped;

  const body = symbol ? applyPosition(symbol, numberStr, position) : numberStr;

  return (value < 0 ? '-' : '') + body;
}

/*
 * Money arithmetic in integer cents. Adding decimal strings as floats drifts
 * (0.7 + 0.1 = 0.7999999999999999), and a drifted sum turns "Paid in full"
 * into "Amount due $0.00" or refuses a refund of the exact remainder. Every
 * sum, difference and comparison of amounts goes through whole cents; a
 * decimal string comes back only for display or for the API.
 */

const DECIMAL_RE = /^(-)?(\d*)(?:[.,](\d*))?$/;

/**
 * "40.00", "40,00", "40.5", "40", ".5" → whole cents (4000, 4000, 4050, 4000, 50).
 * Accepts one "." or "," as the decimal separator and nothing else — no thousands
 * separators, no currency sign. Digits past the second decimal place are allowed
 * only when they are zeros ("40.000"); anything finer is not a cent amount → null.
 * Blank or malformed input → null.
 */
export function parseMoneyToCents(input: string | number | null | undefined): number | null {
  if (input === null || input === undefined) return null;
  const text = String(input).trim();
  const m = DECIMAL_RE.exec(text);
  if (!m) return null;
  const [, minus, whole = '', fraction = ''] = m;
  if (whole === '' && fraction === '') return null;
  if (fraction.length > 2 && /[^0]/.test(fraction.slice(2))) return null;
  const cents = Number(whole || '0') * 100 + Number((fraction + '00').slice(0, 2));
  if (!Number.isSafeInteger(cents)) return null;
  return minus && cents !== 0 ? -cents : cents;
}

/** A server amount as cents; a missing or malformed value counts as 0. */
export function moneyToCents(value: string | number | null | undefined): number {
  return parseMoneyToCents(value) ?? 0;
}

/** 4050 → "40.50", -125 → "-1.25": the dot-decimal string MoneyDisplay and the REST API take. */
export function centsToAmount(cents: number): string {
  const whole = Math.trunc(cents);
  const abs = Math.abs(whole);
  const text = `${Math.floor(abs / 100)}.${String(abs % 100).padStart(2, '0')}`;
  return whole < 0 ? `-${text}` : text;
}

/** Puts the configured currency symbol before/after an already formatted number (the PHP positions). */
export function applyPosition(symbol: string, number: string, position: string): string {
  switch (position) {
    case 'after':
      return number + symbol;
    case 'before_with_space':
      return symbol + SPACE + number;
    case 'after_with_space':
      return number + SPACE + symbol;
    case 'before':
    default:
      return symbol + number;
  }
}
