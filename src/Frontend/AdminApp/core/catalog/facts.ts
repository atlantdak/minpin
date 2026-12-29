// Small facts the catalog screens derive from data they already have. No requests, no DOM.
import { __, _n, sprintf } from '@core/i18n';


export type CouponState = 'active' | 'expired' | 'used-up';

/** Mirrors CouponRepository: the expiry day itself no longer works, and a limit of 0 is no limit. */
export function couponState(
  coupon: { date_expires?: string | null; max_usage?: number | null; usage_count?: number },
  today: string,
): CouponState {
  if (coupon.date_expires && coupon.date_expires.slice(0, 10) < today) return 'expired';
  if (coupon.max_usage && (coupon.usage_count ?? 0) >= coupon.max_usage) return 'used-up';
  return 'active';
}

export function usageLabel(used: number, limit: number | null | undefined): string {
  return limit
    /* translators: 1: times used, 2: how many times it may be used. */
    ? sprintf(__('%1$d of %2$d', 'minpin'), used, limit)
    /* translators: %d: times used. */
    : sprintf(__('%d, no limit', 'minpin'), used);
}

export function durationLabel(minutes: number): string {
  const hours = Math.floor(minutes / 60);
  const rest = minutes % 60;
  return [
    /* translators: %d: hours. */
    hours ? sprintf(__('%d h', 'minpin'), hours) : '',
    /* translators: %d: minutes. */
    rest || !hours ? sprintf(__('%d min', 'minpin'), rest) : '',
  ].filter(Boolean).join(' ');
}

export function listNames(names: string[], shown = 2): string {
  if (names.length === 0) return '—';
  const head = names.slice(0, shown).join(', ');
  const more = names.length - shown;
  /* translators: 1: names, 2: how many more there are. */
  return more > 0 ? sprintf(_n('%1$s and %2$d more', '%1$s and %2$d more', more, 'minpin'), head, more) : head;
}

export interface StatusCounts { all: number; active: number; inactive: number; trashed: number }

/** Counts per status, or null when the loaded page is not the whole list. */
export function statusCounts(
  page: { items: { status_enum: string }[]; totalItems: number } | undefined,
): StatusCounts | null {
  if (!page || page.items.length !== page.totalItems) return null;
  const of = (status: string) => page.items.filter((i) => i.status_enum === status).length;
  return { all: page.totalItems, active: of('published'), inactive: of('draft'), trashed: of('trashed') };
}

export function whoWorksAt(map: ReadonlyMap<number, readonly number[]> | undefined, locationId: number): number[] {
  return [...(map ?? [])].filter(([, ids]) => ids.includes(locationId)).map(([id]) => id);
}

/** No 0/O, 1/I/L: the code is read from a card or said over the phone. */
const CODE_LETTERS = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

export function couponCode(): string {
  const bytes = crypto.getRandomValues(new Uint8Array(8));
  return Array.from(bytes, (b) => CODE_LETTERS[b % CODE_LETTERS.length]).join('');
}
