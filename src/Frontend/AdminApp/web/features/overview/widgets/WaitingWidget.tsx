// WaitingWidget.tsx — what needs the viewer: requests to confirm and today's visits not paid in full.
import React, { useRef, useState } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { WidgetCard } from './WidgetCard';
import { MoreLink } from './MoreLink';
import type { WaitingRow } from '@core/schemas/overview.schema';
import { Link } from '@web/router/Link';
import { useCan } from '@web/capabilities/useCan';
import { Mascot } from '@web/components/ui/Mascot';
import { ConfirmBookingButton } from '@web/features/bookings/ConfirmBookingButton';
import { TO_CONFIRM_STATUSES } from '@web/features/bookings/filters/bookingPresets';
import { useSiteFormat } from '../siteFormat';
import { dayLabel, timeLabel } from '../when';

/** Rows in sight before "Show all": about as tall as the chart beside it. */
const SHOWN = 5;

export function WaitingWidget({ rows }: { rows: WaitingRow[] }) {
  const canConfirm = useCan('minpin_manage_bookings');
  const seesMoney = useCan('minpin_read_payments');
  const site = useSiteFormat();
  const box = useRef<HTMLDivElement>(null);
  const [all, setAll] = useState(false);

  return (
    <WidgetCard
      title={__('Waiting for you', 'minpin')}
      subtitle={seesMoney ? __('Requests to confirm and payments due today', 'minpin') : __('Requests to confirm', 'minpin')}
      action={rows.some((row) => row.kind === 'confirm') ? (
        <MoreLink
          to={{ module: 'bookings', view: 'list', params: { status: TO_CONFIRM_STATUSES.join(',') } }}
          label={__('View all', 'minpin')}
          about={__('requests to confirm', 'minpin')}
        />
      ) : undefined}
    >
      <div ref={box} tabIndex={-1} className="ov-wait">
        {rows.length === 0 ? (
          <div className="ov-wait__empty">
            <Mascot pose="flat" />
            <p>{__('Nothing is waiting. All requests are answered.', 'minpin')}</p>
          </div>
        ) : (
          <ul>
            {(all ? rows : rows.slice(0, SHOWN)).map((row) => {
              const when = row.at ? `${dayLabel(row.at, site)}, ${timeLabel(row.at, site)}` : '';
              return (
                <li key={`${row.kind}-${row.booking_id}`} className="ov-wait__row">
                  <div className="ov-wait__text">
                    <Link to={{ module: 'bookings', view: 'detail', entityId: row.booking_id }} className="ov-wait__name">
                      {row.customer}
                    </Link>
                    <span>{[row.service, when].filter(Boolean).join(', ')}</span>
                    <span className={row.kind === 'unpaid' ? 'ov-wait__due' : undefined}>
                      {row.kind === 'unpaid' ? sprintf(/* translators: %s: an amount of money. */ __('%s to pay', 'minpin'), row.amount) : row.amount}
                    </span>
                  </div>
                  {row.kind === 'confirm' && canConfirm ? (
                    // The row goes away: keep the keyboard in this card.
                    <ConfirmBookingButton bookingId={row.booking_id} customer={row.customer} onConfirmed={() => box.current?.focus()} />
                  ) : (
                    <Link
                      to={{ module: 'bookings', view: 'detail', entityId: row.booking_id }}
                      className="btn btn--outline"
                      aria-label={sprintf(/* translators: 1: booking number, 2: customer. */ __('Open booking #%1$d, %2$s', 'minpin'), row.booking_id, row.customer)}
                    >
                      {__('Open', 'minpin')}
                    </Link>
                  )}
                </li>
              );
            })}
          </ul>
        )}
        {rows.length > SHOWN && (
          <button type="button" className="ov-more ov-wait__all" aria-expanded={all} onClick={() => setAll(!all)}>
            {all ? __('Show less', 'minpin') : sprintf(/* translators: %d: number of rows. */ __('Show %d more', 'minpin'), rows.length - SHOWN)}
          </button>
        )}
      </div>
    </WidgetCard>
  );
}
