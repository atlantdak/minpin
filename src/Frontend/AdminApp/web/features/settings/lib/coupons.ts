// "You have 3 active coupons, but customers can’t use them while this is off."
import type { CouponEntity } from '@core/schemas/coupons.schema';

/** Coupons that neither expired (by today, Y-m-d) nor ran out of uses. */
export function countUsableCoupons(items: CouponEntity[], todayYmd: string): number {
  return items.filter((c) => {
    const expires = c.date_expires ? c.date_expires.slice(0, 10) : '';
    const notExpired = expires === '' || expires >= todayYmd;
    const notUsedUp = !c.max_usage || (c.usage_count ?? 0) < c.max_usage;
    return notExpired && notUsedUp;
  }).length;
}
