// src/Frontend/AdminApp/web/features/overview/widgets/RecentBookingsWidget.tsx
import React from 'react';
import { WidgetCard } from './WidgetCard';
import type { OverviewBookingRow } from '@core/schemas/overview.schema';
import { Badge } from '@web/components/ui/Badge';
import { bookingStatusTone, bookingStatusLabel } from '@web/components/ui/bookingStatusTone';
import type { BookingStatus } from '@core/schemas/booking.schema';
import { Link } from '@web/router/Link';
import { useCanOpenModule } from '@web/capabilities/useCanOpenModule';
import { Avatar } from '@web/components/ui/Avatar';
import { __, sprintf } from '@wordpress/i18n';
import { MoreLink } from './MoreLink';
import { useSiteFormat } from '../siteFormat';
import { dayLabel, timeLabel } from '../when';

function StatusPill({ status }: { status: BookingStatus }) {
  return <Badge tone={bookingStatusTone(status)}>{bookingStatusLabel(status)}</Badge>;
}

export function RecentBookingsWidget({ rows }: { rows: OverviewBookingRow[] }) {
  const canOpen = useCanOpenModule();
  const site = useSiteFormat();
  return (
    <WidgetCard
      title={__('Recent bookings', 'minpin')}
      action={canOpen('bookings') ? (
        <MoreLink to={{ module: 'bookings', view: 'list' }} label={__('View all', 'minpin')} about={__('bookings', 'minpin')} />
      ) : undefined}
      bodyClassName="ov-recent"
    >
      {rows.length === 0 ? (
        <p className="ov-empty">{__('No bookings yet.', 'minpin')}</p>
      ) : (
        <>
          <div className="ov-recent__head" aria-hidden="true">
            <span>{__('Customer', 'minpin')}</span>
            <span>{__('Service', 'minpin')}</span>
            <span>{__('When', 'minpin')}</span>
            <span className="ov-recent__price">{__('Price', 'minpin')}</span>
            <span>{__('Status', 'minpin')}</span>
          </div>
          <ul>
            {rows.map((row) => {
              const day = dayLabel(row.at, site);
              const time = timeLabel(row.at, site);
              const name = [
                sprintf(/* translators: %d: booking number. */ __('View booking #%d', 'minpin'), row.booking_id),
                row.customer.name, row.service, `${day} ${time}`, row.price, bookingStatusLabel(row.status),
              ].join(', ');
              return (
                <li key={row.id}>
                  <Link to={{ module: 'bookings', view: 'detail', entityId: row.booking_id }} aria-label={name} className="ov-recent__row">
                    <span className="ov-recent__who">
                      <Avatar name={row.customer.name} size="md" />
                      <span className="ov-two">
                        <b>{row.customer.name}</b>
                        <span>#{row.booking_id}</span>
                      </span>
                    </span>
                    <span className="ov-two ov-recent__service">
                      <b>{row.service}</b>
                      {row.employee && <span>{row.employee}</span>}
                    </span>
                    <span className="ov-two ov-recent__when">
                      <b>{day}</b>
                      <span>{time}</span>
                    </span>
                    <span className="ov-recent__price">{row.price}</span>
                    <span className="ov-recent__status"><StatusPill status={row.status} /></span>
                  </Link>
                </li>
              );
            })}
          </ul>
        </>
      )}
    </WidgetCard>
  );
}
