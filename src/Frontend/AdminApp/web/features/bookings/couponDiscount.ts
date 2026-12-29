// couponDiscount.ts — what a checked coupon takes off the visits, before the server counts it itself.
import { centsToAmount, moneyToCents } from '@core/format/money';
import type { CouponValidationResult } from './CouponField';

interface PricedVisit {
  service_id: number;
  price?: string | null;
}

/** The discount as money, never more than the visits it is for. */
export function couponDiscountOf(coupon: CouponValidationResult, visits: readonly PricedVisit[]): string {
  const { applies_to: services, covers } = coupon;
  const base = visits
    .filter((visit, i) => (covers?.length === visits.length ? covers[i] : services === undefined || services.length === 0 || services.includes(visit.service_id)))
    .reduce((sum, visit) => sum + moneyToCents(visit.price), 0);
  const off = coupon.percent_off
    ? Math.round((base * Number(coupon.percent_off)) / 100)
    : moneyToCents(coupon.discount ?? coupon.discount_amount);
  // Before a service is chosen there is nothing to compare with.
  return centsToAmount(visits.every((visit) => visit.price == null) ? off : Math.min(base, off));
}
