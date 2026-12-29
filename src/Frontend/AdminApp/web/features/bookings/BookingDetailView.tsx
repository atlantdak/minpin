import React, { useState, useEffect, useRef } from 'react';
import { useSetRoute } from '@web/router/RouterProvider';
import { useBooking, useDeleteBooking } from '@/features/bookings/booking-queries';
import type { BookingCapabilities } from '@core/types/boot-payload';
import { useBookingCapabilities } from '@web/capabilities/useBookingCapabilities';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { CustomerSnapshotCard } from './CustomerSnapshotCard';
import { FsmActionBar } from './FsmActionBar';
import { BookingNotes } from './BookingNotes';
import { HistoryNote } from './HistoryNote';
import { StatusTimeline } from './StatusTimeline';
import { PaymentCard } from './PaymentCard';
import { canSeePayments } from './paymentMath';
import { BookingEmailsCard } from './BookingEmailsCard';
import { BookingReservations } from './BookingReservations';
import { AddonActionList } from './AddonActionList';
import { HardDeleteDialog } from './HardDeleteDialog';
import { cancelledLine, cancelReasonText, originLabel } from './bookingCancellation';
import { formatSiteTime } from './bookingRowFormat';
import { PageHeader } from '@web/components/layout/PageHeader';
import { Page } from '@web/components/layout/Page';
import { EmptyState } from '@web/components/feedback/EmptyState';
import { LoadError } from '@web/components/feedback/LoadError';
import { Sk, Skeleton } from '@web/components/feedback/Skeleton';
import { ApiError } from '@core/api/restClient';
import { Badge } from '@web/components/ui/Badge';
import { bookingStatusTone, bookingStatusLabel } from '@web/components/ui/bookingStatusTone';
import { useOptionalBootPayload } from '@web/providers/BootProvider';
import { useMarkActivityRead } from '@/features/activity/useActivity';
import type { BookingEntity, BookingStatus } from '@core/schemas/booking.schema';
import { __, sprintf } from '@wordpress/i18n';

/**
 * The customer's name for the header. The snapshot name can arrive as an EMPTY STRING (seeded and
 * pre-M2a bookings); the profile name from _embedded.customer comes next (F45), then the email,
 * then the record number — never a blank.
 */
function customerDisplayName(booking: BookingEntity): string {
  const snapshot = booking.customer?.name?.trim() ?? '';
  const profile = booking._embedded?.customer?.[0]?.name?.trim() ?? '';
  const email = booking.customer?.email?.trim() ?? '';
  const id = booking.customer?.id ?? booking.customer_id;
  return snapshot || profile || email || (id ? `${__('Customer', 'minpin')} #${id}` : __('Guest', 'minpin'));
}

/** "18 May 2026, 11:00" in the site time zone and locale; null for a missing or broken timestamp. */
function formatCreated(iso: string | null | undefined, timeZone: string, locale: string): string | null {
  if (!iso) return null;
  const date = new Date(iso);
  if (Number.isNaN(date.getTime())) return null;
  try {
    const day = new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'long', year: 'numeric', timeZone }).format(date);
    return `${day}, ${formatSiteTime(iso, timeZone)}`;
  } catch {
    return null;
  }
}

interface Props {
  bookingId: number;
  testId?: string;
  /** Optional override — used in tests for dependency injection; production omits this. */
  capabilities?: BookingCapabilities;
  /**
   * Filter params snapshot to restore when navigating back to the list (the "Bookings" breadcrumb).
   * Passed by BookingsFeature when rendering the full-page detail route.
   */
  /** Where the way back leads: the list or the calendar this page was opened from. */
  returnView?: 'list' | 'calendar';
  returnParams?: Record<string, string>;
}

function DetailSkeleton() {
  const card = (lines: number) => (
    <div className="detail-card">
      <div className="detail-card__hd"><Sk w={110} h={20} /></div>
      <div className="detail-card__bd sk-lines">
        {Array.from({ length: lines }, (_, i) => <Sk key={i} w={`${90 - (i % 3) * 18}%`} />)}
      </div>
    </div>
  );
  return (
    <Skeleton label={__('Loading booking', 'minpin')} className="booking-detail__sk">
      <div className="detail-status"><Sk w={180} h={24} /><Sk w={220} h="var(--ctl-md)" /></div>
      <div className="booking-detail__grid">
        <div className="booking-detail__main">{card(5)}{card(4)}</div>
        <div className="booking-detail__side">{card(4)}{card(3)}</div>
      </div>
    </Skeleton>
  );
}

export function BookingDetailView({
  bookingId,
  testId,
  capabilities: capabilitiesProp,
  onDeleted,
  returnView = 'list',
  returnParams = {},
}: Props & { onDeleted?: () => void }) {
  const setRoute = useSetRoute();
  const hookCaps = useBookingCapabilities();
  const capabilities = capabilitiesProp ?? hookCaps;
  const { isLoading, data: booking, error, refetch } = useBooking(bookingId);
  const { addNotice } = useAppNotices();
  const deleteMutation = useDeleteBooking();
  // Reservation wall times are in the row's time zone (its timezone, else the site zone the boot
  // payload carries) (spec F52). Dates on this page are shown in the site zone and locale.
  const boot = useOptionalBootPayload();
  const siteTimeZone = boot?.env.timezone ?? 'UTC';
  const locale = boot?.env.localeBcp47 ?? 'en-US';
  const [showDeleteDialog, setShowDeleteDialog] = useState(false);

  // Task 5 (bell): opening a booking clears its own activity (new /
  // cancelled / paid). Silent — no toast, errors ignored — this is bell
  // housekeeping, not a user-facing action. Fires once per bookingId, via a
  // ref so an unstable `mutate` identity across renders can't refire it.
  const markActivityRead = useMarkActivityRead();
  const markActivityReadRef = useRef(markActivityRead.mutate);
  markActivityReadRef.current = markActivityRead.mutate;
  useEffect(() => {
    markActivityReadRef.current({ booking_ids: [bookingId] });
  }, [bookingId]);

  /* translators: %d: the number of the booking. */
  const title = sprintf(__('Booking #%d', 'minpin'), bookingId);
  const breadcrumbs = [
    { label: __('Overview', 'minpin'), to: { module: 'home', view: 'overview' } },
    { label: __('Bookings', 'minpin'), to: { view: returnView, entityId: null, params: returnParams } },
    { label: `#${bookingId}` },
  ];
  if (isLoading) return (
    <div className="booking-detail">
      <PageHeader title={title} breadcrumbs={breadcrumbs} />
      <DetailSkeleton />
    </div>
  );
  // The server answers the same 404 for a booking that does not exist and for one outside the
  // viewer's scope; the screen says the same for both, so it does not reveal which it was.
  const trail = [
    { label: __('Overview', 'minpin'), to: { module: 'home' } },
    { label: __('Bookings', 'minpin'), to: { view: returnView, entityId: null, params: returnParams } },
    { label: __('Booking', 'minpin') },
  ];
  if (error instanceof ApiError && error.status === 404) return (
    <Page title={__('Booking', 'minpin')} breadcrumbs={trail}>
      <EmptyState
        pose="think"
        title={__('Booking not found', 'minpin')}
        action={{
          label: __('Back to Bookings', 'minpin'),
          onClick: () => setRoute({ view: returnView, entityId: null, params: returnParams }),
        }}
      />
    </Page>
  );
  if (error || !booking) return (
    <Page title={__('Booking', 'minpin')} breadcrumbs={trail}>
      <LoadError error={error} onRetry={() => void refetch()} />
    </Page>
  );

  const bk = booking;

  const canHardDelete = capabilities.manage_options && bk.status === 'cancelled';

  async function handleHardDelete() {
    await deleteMutation.mutateAsync({ id: bookingId, force: true });
    addNotice({ status: 'success', content: __('Booking deleted', 'minpin') });
    setShowDeleteDialog(false);
    if (onDeleted) {
      onDeleted();
    } else {
      // The booking no longer exists: stay on its page and every card would describe nothing.
      setRoute({ view: returnView, entityId: null, params: returnParams });
    }
  }

  const customerName = customerDisplayName(bk);
  const created = formatCreated(bk.date_created_gmt, siteTimeZone, locale);
  const cancelled = formatCreated(bk.date_cancelled_gmt, siteTimeZone, locale);
  const cancelReason = bk.cancellation ? cancelReasonText(bk.cancellation) : '';
  const visitTitle = (bk.reservations?.length ?? 0) > 1 ? __('Visits', 'minpin') : __('Visit', 'minpin');
  const hasNotes = Boolean(bk.customer_notes?.trim() || bk.internal_notes?.trim());
  const cardId = (name: string) => `booking-${bookingId}-${name}`;

  return (
    <>
      <div className="booking-detail" data-testid={testId}>
        <PageHeader
          title={title}
          subtitle={customerName}
          breadcrumbs={breadcrumbs}
        />

        {/* Where the booking stands and what can be done about it, before anything else. */}
        <section className="detail-status" aria-label={__('Status', 'minpin')}>
          <div className="detail-status__now">
            <Badge tone={bookingStatusTone(bk.status)} withDot data-testid="booking-status-badge">
              {bookingStatusLabel(bk.status)}
            </Badge>
            {created && (
              <span className="detail-status__made">
                {sprintf(/* translators: %s: date and time. */ __('Created %s', 'minpin'), created)}
              </span>
            )}
            <span className="detail-status__made" data-testid="booking-origin">
              {sprintf(/* translators: %s: where the booking came from, e.g. "Booking form". */ __('Source: %s', 'minpin'), originLabel(bk.origin))}
              {bk.created_by ? ` (${bk.created_by})` : ''}
            </span>
          </div>
          <FsmActionBar
            status={bk.status}
            bookingId={bk.id}
            ahead={(bk.reservations?.length ?? 0) > 0 && bk.reservations!.every((r) => Date.parse(r.start_gmt) > Date.now())}
            onTransition={(_target: BookingStatus) => void refetch()}
            capabilities={capabilities}
            onRefetch={() => refetch()}
            onHardDelete={canHardDelete ? () => setShowDeleteDialog(true) : undefined}
          />
          {cancelled && (
            <div className="detail-status__cancelled" data-testid="booking-cancellation">
              <p>{cancelledLine(bk.cancellation, cancelled)}</p>
              {cancelReason && (
                <p>{sprintf(/* translators: %s: why the booking was cancelled. */ __('Reason: %s', 'minpin'), cancelReason)}</p>
              )}
              {cancelReason && bk.cancellation?.by === 'staff' && (
                <p className="detail-status__made">
                  {bk.cancellation.show_to_customer ? __('The customer sees this reason.', 'minpin') : __('The customer does not see this reason.', 'minpin')}
                </p>
              )}
            </div>
          )}
        </section>

        {/* Two independent columns at ≥ 960px of container width; one column below, in the order
            Visit, Payment, Customer, Notes, Emails, History. */}
        <div className="booking-detail__grid">
          <div className="booking-detail__main">
            <section className="detail-card detail-card--appointment" aria-labelledby={cardId('appointment')}>
              <div className="detail-card__hd">
                <h2 id={cardId('appointment')} className="detail-card__title">{visitTitle}</h2>
              </div>
              <div className="detail-card__bd">
                {/* One reservation is added or changed at a time in its own editor, saved at once. */}
                <BookingReservations
                  booking={bk}
                  siteTimeZone={siteTimeZone}
                  locale={locale}
                  readOnly={!capabilities.manage_bookings}
                />
              </div>
            </section>

            {(bk.addon_actions ?? []).map((card, i) => (
              <section key={i} className="detail-card" aria-labelledby={cardId(`addon-${i}`)} data-testid="addon-actions">
                <div className="detail-card__hd">
                  <h2 id={cardId(`addon-${i}`)} className="detail-card__title">{card.title}</h2>
                </div>
                <div className="detail-card__bd">
                  <AddonActionList card={card} onDone={() => void refetch()} />
                </div>
              </section>
            ))}

            {/* Payment: prices, totals, what is due, the payments and their refunds. Only for a
                viewer who may read or manage payments. */}
            {canSeePayments(capabilities) && (
              <section className="detail-card detail-card--payment" aria-labelledby={cardId('payment')}>
                <div className="detail-card__hd">
                  <h2 id={cardId('payment')} className="detail-card__title">{__('Payment', 'minpin')}</h2>
                </div>
                <div className="detail-card__bd">
                  <PaymentCard booking={bk} capabilities={capabilities} />
                </div>
              </section>
            )}
          </div>

          <div className="booking-detail__side">
            <section className="detail-card detail-card--customer" aria-labelledby={cardId('customer')}>
              <div className="detail-card__hd">
                <h2 id={cardId('customer')} className="detail-card__title">{__('Customer', 'minpin')}</h2>
              </div>
              <div className="detail-card__bd">
                <CustomerSnapshotCard
                  customer={bk.customer}
                  profile={bk._embedded?.customer?.[0]}
                  termsAccepted={formatCreated(bk.terms_accepted_gmt, siteTimeZone, locale)}
                  currency={bk.currency}
                />
              </div>
            </section>

            {bk.addon_details !== undefined && bk.addon_details.length > 0 && (
              <section className="detail-card" aria-labelledby={cardId('addons')} data-testid="addon-details">
                <div className="detail-card__hd">
                  <h2 id={cardId('addons')} className="detail-card__title">{__('Additional details', 'minpin')}</h2>
                </div>
                <div className="detail-card__bd">
                  <dl className="detail-facts">
                    {bk.addon_details.map(({ label, value }, i) => (
                      <div key={i}>
                        <dt>{label}</dt>
                        <dd>{value}</dd>
                      </div>
                    ))}
                  </dl>
                </div>
              </section>
            )}

            {(hasNotes || capabilities.manage_bookings) && (
              <section className="detail-card detail-card--notes" aria-labelledby={cardId('notes')}>
                <div className="detail-card__hd">
                  <h2 id={cardId('notes')} className="detail-card__title">{__('Notes', 'minpin')}</h2>
                </div>
                <div className="detail-card__bd">
                  <BookingNotes booking={bk} readOnly={!capabilities.manage_bookings} />
                </div>
              </section>
            )}

            <BookingEmailsCard
              bookingId={bookingId}
              titleId={cardId('emails')}
              siteTimeZone={siteTimeZone}
              locale={locale}
              canResend={capabilities.manage_bookings === true}
            />

            <section className="detail-card detail-card--history" aria-labelledby={cardId('history')}>
              <div className="detail-card__hd">
                <h2 id={cardId('history')} className="detail-card__title">{__('History', 'minpin')}</h2>
              </div>
              <div className="detail-card__bd">
                <StatusTimeline
                  entries={bk._embedded?.activity_log ?? []}
                  siteTimezone={siteTimeZone}
                  locale={locale}
                />
                {capabilities.manage_bookings && <HistoryNote bookingId={bookingId} />}
              </div>
            </section>
          </div>
        </div>
      </div>

      {showDeleteDialog && (
        <HardDeleteDialog
          bookingId={bookingId}
          onDelete={handleHardDelete}
          onClose={() => setShowDeleteDialog(false)}
        />
      )}
    </>
  );
}
