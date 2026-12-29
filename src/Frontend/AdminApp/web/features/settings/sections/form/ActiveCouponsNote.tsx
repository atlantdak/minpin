// "You have 3 active coupons, but customers can’t use them while this is off."
// Mounted only while coupons are off and the viewer may manage coupons: hooks
// can't be called conditionally and useCoupons has no `enabled`, so without
// the right there is no GET /coupons at all.
import * as React from 'react';
import { _n, sprintf } from '@wordpress/i18n';
import { useCoupons } from '@core/queries/useCoupons';
import { useRestClient } from '@web/providers/RestClientProvider';
import { useBootPayload } from '@web/providers/BootProvider';
import { IconAlertTriangle } from '@web/components/ui/Icons';
import { siteToday } from '@web/features/bookings/filters/bookingDateRange';
import { countUsableCoupons } from '../../lib/coupons';

export function ActiveCouponsNote() {
  const client = useRestClient();
  const timezone = useBootPayload().env.timezone ?? 'UTC';
  const coupons = useCoupons(client, { per_page: 100 });
  const items = coupons.data?.items ?? [];
  const n = countUsableCoupons(items, siteToday(timezone, new Date()));
  if (n === 0) return null;
  return (
    <p className="field--full set-note set-note--warn">
      <IconAlertTriangle size={16} />
      <span>
        {sprintf(
          /* translators: %d: how many coupons can still be used. */
          _n(
            'You have %d active coupon, but customers can’t use it while this is off.',
            'You have %d active coupons, but customers can’t use them while this is off.',
            n,
            'minpin',
          ),
          n,
        )}
      </span>
    </p>
  );
}
