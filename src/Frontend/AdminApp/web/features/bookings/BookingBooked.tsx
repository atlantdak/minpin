// BookingBooked.tsx — what New booking shows once the booking is made. Everything on it is the saved
// booking, not the form: the total is the one the server counted.
import React, { useEffect, useRef } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { useBooking } from '@/features/bookings/booking-queries';
import { useOptionalBootPayload } from '@web/providers/BootProvider';
import type { AppRoutePatch } from '@core/routing/AppRoute';
import { useSetRoute } from '@web/router/RouterProvider';
import { PageHeader } from '@web/components/layout/PageHeader';
import { Badge } from '@web/components/ui/Badge';
import { Button } from '@web/components/ui/Button';
import { Mascot } from '@web/components/ui/Mascot';
import { useMoneyFormatter } from '@web/components/ui/MoneyDisplay';
import { bookingStatusLabel, bookingStatusTone } from '@web/components/ui/bookingStatusTone';
import { BookingDetailView } from './BookingDetailView';
import { formatMinutes, reservationMinutes } from './bookingRowFormat';
import { visitWhen } from './visitText';

interface Props {
  bookingId: number;
  /** Where the trail leads; the list by default. */
  back?: AppRoutePatch;
  onAnother: () => void;
  /** Made a moment ago on this page; otherwise the address was opened anew and the booking may be gone. */
  justMade?: boolean;
}

export function BookingBooked({ bookingId, back = { view: 'list' }, onAnother, justMade = false }: Props) {
  const setRoute = useSetRoute();
  const money = useMoneyFormatter();
  const locale = useOptionalBootPayload()?.env.localeBcp47 ?? 'en-US';
  const { data: booking, isLoading } = useBooking(bookingId);
  const title = useRef<HTMLHeadingElement>(null);
  const shown = justMade || booking !== undefined;
  useEffect(() => { if (shown) title.current?.focus(); }, [shown]);

  // Opened by its address: nothing is claimed before the booking is there. Its own page shows the
  // loading, and says when it is gone or did not load.
  if (!justMade && !booking) return <BookingDetailView bookingId={bookingId} />;

  const visits = booking?.reservations ?? [];
  return (
    <div className="minpin-booking-new-view minpin-booking-new-view--booked">
      <PageHeader
        title={__('Booking created', 'minpin')}
        subtitle={`#${bookingId}`}
        breadcrumbs={[
          { label: __('Overview', 'minpin'), to: { module: 'home' } },
          { label: __('Bookings', 'minpin'), to: back },
          { label: __('Booking created', 'minpin') },
        ]}
      />
      <section className="nb-booked" aria-labelledby="nb-booked-title">
        <Mascot pose="cheer" />
        <h2 id="nb-booked-title" ref={title} tabIndex={-1} className="nb-booked__title">{__('It’s booked!', 'minpin')}</h2>
        {booking?.customer?.name && <p className="nb-booked__who">{sprintf(/* translators: %s: customer name. */ __('For %s', 'minpin'), booking.customer.name)}</p>}
        {isLoading && <p className="nb-note" role="status">{__('Loading the details…', 'minpin')}</p>}
        {booking && (
          <dl className="nb-booked__facts">
            {visits.map((v) => {
              const minutes = reservationMinutes(v);
              return (
                <React.Fragment key={v.id}>
                  <div>
                    <dt>{__('Service', 'minpin')}</dt>
                    <dd>{[v.service_name || `#${v.service_id}`, minutes !== null ? formatMinutes(minutes) : null].filter(Boolean).join(', ')}</dd>
                  </div>
                  <div><dt>{__('When', 'minpin')}</dt><dd>{visitWhen(v, locale) ?? '—'}</dd></div>
                  {v.employee_name && <div><dt>{__('Employee', 'minpin')}</dt><dd>{v.employee_name}</dd></div>}
                </React.Fragment>
              );
            })}
            <div>
              <dt>{__('Status', 'minpin')}</dt>
              <dd><Badge tone={bookingStatusTone(booking.status)} withDot>{bookingStatusLabel(booking.status)}</Badge></dd>
            </div>
            <div><dt>{__('Total', 'minpin')}</dt><dd>{money(booking.totals.total, booking.currency)}</dd></div>
          </dl>
        )}
        <div className="nb-booked__actions">
          <Button variant="outline" size="control" onClick={onAnother}>{__('Another one', 'minpin')}</Button>
          <Button variant="primary" size="control" onClick={() => setRoute({ view: 'detail', entityId: bookingId, params: {} })}>
            {__('Open booking', 'minpin')}
          </Button>
        </div>
      </section>
    </div>
  );
}
