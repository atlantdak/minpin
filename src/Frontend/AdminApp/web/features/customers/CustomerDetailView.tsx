// src/Frontend/AdminApp/web/features/customers/CustomerDetailView.tsx
//
// Task 9: the customer detail screen — was completely missing (Customers was
// list-only; every "Open customer profile →" link on a booking, and every row
// in the Customers list, went nowhere). Contact card, Summary card (booking
// stats), and the customer's own bookings, reusing BookingCard for
// the narrow-panel row look rather than writing new card markup.
import React, { useState } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { Page } from '@web/components/layout/Page';
import type { PageAction } from '@web/components/layout/PageHeader';
import { SectionCard } from '@web/components/layout/SectionCard';
import { EmptyState } from '@web/components/feedback/EmptyState';
import { LoadError } from '@web/components/feedback/LoadError';
import { Sk, Skeleton } from '@web/components/feedback/Skeleton';
import { Pagination } from '@web/components/patterns/Pagination';
import { Avatar } from '@web/components/ui/Avatar';
import { IconAlertTriangle, IconDownload, IconEdit2, IconPlus, IconTrash2, IconUserX } from '@web/components/ui/Icons';
import { CustomerAccount } from './CustomerAccount';
import { CustomerNotes } from './CustomerNotes';
import { EditCustomerDialog } from './EditCustomerDialog';
import { CustomerRemovalDialog, type RemovalMode } from './CustomerRemovalDialog';
import { useCustomerExport } from './useCustomerExport';
import { Badge } from '@web/components/ui/Badge';
import { MoneyDisplay } from '@web/components/ui/MoneyDisplay';
import { bookingStatusTone, bookingStatusLabel } from '@web/components/ui/bookingStatusTone';
import { useRestClient } from '@web/providers/RestClientProvider';
import { useOptionalBootPayload } from '@web/providers/BootProvider';
import { useBuildHref, useSetRoute } from '@web/router/RouterProvider';
import { useCan } from '@web/capabilities/useCan';
import { ApiError } from '@core/api/restClient';
import { useCustomer } from '@core/queries/useCustomers';
import { useBookings } from '@/features/bookings/booking-queries';
import { BookingCard } from '@web/features/bookings/BookingCard';
import { paymentWordOf } from '@web/features/bookings/bookingRowFormat';
import { deriveBookingRowInfo } from '@web/features/bookings/deriveBookingRowInfo';
import { formatWhenPrimary, formatSiteTime } from '@web/features/bookings/bookingRowFormat';
import { formatSiteLongDate } from '@core/time/siteTime';
import type { BookingEntity } from '@core/schemas/booking.schema';
import { shownPhone } from './shownPhone';

const PAGE_SIZE = 10;

interface BookingRowProps {
  booking: BookingEntity;
  onClick: (id: number) => void;
  siteTimezone: string;
  locale: string;
  href: string;
}

/**
 * The customer's own bookings row — Task 6 table look (When / Service &
 * employee / Amount / Status; no checkbox, no customer column since every row
 * is already this customer) on wide panels. Reuses the same helpers/constants
 * as BookingRow.tsx so formatting can never drift between the two screens.
 *
 * Renders ONLY the <tr> — the narrow-panel card (BookingCard, Task 8) is a
 * separate sibling list (.cust-bookings-cards) toggled by the same CSS
 * container query, not rendered per-row here. Fixed after a review defect:
 * this component used to also render a <BookingCard> as a Fragment sibling
 * of the <tr>, which is invalid inside <tbody> and, since that card had no
 * hiding class of its own, showed every booking a 3rd time regardless of
 * panel width.
 */
function CustomerBookingRow({ booking, onClick, siteTimezone, locale, href }: BookingRowProps) {
  const { id, status, totals, currency, payment_status } = booking;
  const { firstReservation, serviceLabel, employeeLocationLabel } = deriveBookingRowInfo(booking);
  const paymentWord = paymentWordOf(booking);

  return (
    <tr onClick={() => onClick(id)}>
      <td>
        {firstReservation ? (
          <div className="bk-cell">
            {/* The keyboard's way into the booking; a plain click is the row's. */}
            <a
              className="elv__row-name cat-link"
              href={href}
              onClick={(e) => (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey ? e.stopPropagation() : e.preventDefault())}
            >
              {formatWhenPrimary(firstReservation.start_gmt, siteTimezone, locale)}
            </a>
            <span className="elv__row-sub">
              {formatSiteTime(firstReservation.start_gmt, siteTimezone)}
              {'–'}
              {formatSiteTime(firstReservation.end_gmt, siteTimezone)} · #{id}
            </span>
          </div>
        ) : (
          <span>—</span>
        )}
      </td>
      <td>
        <div className="bk-cell">
          <span className="elv__row-name">{serviceLabel}</span>
          {employeeLocationLabel && <span className="elv__row-sub">{employeeLocationLabel}</span>}
        </div>
      </td>
      <td>
        <div className="bk-cell bk-cell--right">
          <span className="elv__row-name"><MoneyDisplay amount={totals.total} currency={currency} /></span>
          <span className={`elv__row-sub ${paymentWord.className}`.trim()}>{paymentWord.label}</span>
        </div>
      </td>
      <td>
        <Badge tone={bookingStatusTone(status)} withDot>{bookingStatusLabel(status)}</Badge>
      </td>
    </tr>
  );
}

interface Props {
  customerId: number;
}

const BookingRowsSkeleton = () => <div className="sk-lines">{[0, 1, 2].map((i) => <Sk key={i} h={40} />)}</div>;

export function CustomerDetailView({ customerId }: Props) {
  const client = useRestClient();
  const setRoute = useSetRoute();
  const buildHref = useBuildHref();
  const boot = useOptionalBootPayload();
  const canPii = useCan('minpin_read_customers_pii');
  const timezone = boot?.env.timezone ?? 'UTC';
  const locale = boot?.env.localeBcp47 ?? 'en-US';
  const currency = boot?.settingsSummary.currency ?? 'USD';

  const canManage = useCan('minpin_manage_customers');
  const canBook = useCan('minpin_manage_bookings');
  const [editing, setEditing] = useState(false);
  const [removing, setRemoving] = useState<RemovalMode | null>(null);
  const exporting = useCustomerExport(customerId);

  const [page, setPage] = useState(1);

  const { data: customer, isLoading, error, refetch } = useCustomer(client, customerId);
  const { data: bookingsPage, isLoading: bookingsLoading, error: bookingsError } = useBookings({
    customer_id: customerId,
    page,
    per_page: PAGE_SIZE,
  });

  function backToCustomers(): void {
    setRoute({ module: 'customers', view: 'list', entityId: null, params: {} });
  }

  function openBooking(id: number): void {
    setRoute({ module: 'bookings', view: 'detail', entityId: id, params: {} });
  }

  if (isLoading) {
    return (
      <Page
        title={__('Customer', 'minpin')}
        breadcrumbs={[
          { label: __('Overview', 'minpin'), to: { module: 'home' } },
          { label: __('Customers', 'minpin'), to: { module: 'customers', view: 'list' } },
          { label: __('Customer', 'minpin') },
        ]}
      >
        <Skeleton label={__('Loading customer', 'minpin')} className="page">
          {canBook && <div className="sk-actions"><Sk w={220} h="var(--ctl-md)" /></div>}
          <div className="cat-customer">
            <div className="cust-detail-grid__contact"><Sk w={48} h={48} className="sk-round" /><Sk w="45%" /></div>
            <div className="cat-stats">
              {[0, 1, 2].map((i) => <div key={i} className="sk-lines"><Sk w="60%" h={12} /><Sk w="40%" h={18} /></div>)}
            </div>
          </div>
          <div className="ov-sk-card"><Sk w={120} h={20} /><BookingRowsSkeleton /></div>
        </Skeleton>
      </Page>
    );
  }

  if (error || !customer) {
    return (
      <Page
        title={__('Customer', 'minpin')}
        breadcrumbs={[
          { label: __('Overview', 'minpin'), to: { module: 'home' } },
          { label: __('Customers', 'minpin'), to: { module: 'customers', view: 'list' } },
          { label: __('Customer', 'minpin') },
        ]}
      >
        {error && !(error instanceof ApiError && error.status === 404) ? (
          <LoadError error={error} onRetry={() => void refetch()} />
        ) : (
          <EmptyState
            pose="think"
            title={__('Customer not found', 'minpin')}
            action={{ label: __('Back to Customers', 'minpin'), onClick: backToCustomers }}
          />
        )}
      </Page>
    );
  }

  // The server tells a branch manager neither the profile's dates nor its contacts.
  const sinceLabel = customer.date_created_gmt === undefined ? undefined : sprintf(
    __('Customer since %s', 'minpin'),
    formatSiteLongDate(customer.date_created_gmt, timezone, locale),
  );
  const contactsWithheld = customer.email === undefined && customer.phone === undefined;

  const bookings = bookingsPage?.data ?? [];
  const totalItems = bookingsPage?.totalItems ?? 0;
  const totalPages = bookingsPage?.totalPages ?? 1;

  const showEmail = canPii && !!customer.email;
  const phone = shownPhone(customer);
  const showPhone = canPii && !!phone;
  const hasContact = showEmail || showPhone;

  const editable = canManage && !customer.is_erased;
  const { removal } = customer;
  const notErased = removal?.failed_addons ?? [];
  const moreActions: PageAction[] = [
    ...(exporting.allowed ? [{ id: 'export', label: __('Export data', 'minpin'), icon: <IconDownload size={16} />, disabled: exporting.isPending, onClick: exporting.run }] : []),
    ...(removal && (!customer.is_erased || notErased.length > 0) ? [{
      id: 'erase',
      label: customer.is_erased ? __('Finish erasing…', 'minpin') : __('Erase personal data…', 'minpin'),
      icon: <IconUserX size={16} />,
      variant: 'danger' as const,
      onClick: () => setRemoving('erase'),
    }] : []),
    ...(removal ? [{ id: 'delete', label: __('Delete customer…', 'minpin'), icon: <IconTrash2 size={16} />, variant: 'danger' as const, onClick: () => setRemoving('delete') }] : []),
  ];
  const contacts = customer.is_erased ? (
    <p className="cat-note">{notErased.length > 0 ? __('Name, contacts and notes were erased.', 'minpin') : __('Personal data of this customer was erased.', 'minpin')}</p>
  ) : hasContact ? (
    <ul className="cat-customer__links">
      {showEmail && <li><a className="cat-link" href={`mailto:${customer.email}`}>{customer.email}</a></li>}
      {showPhone && <li><a className="cat-link" href={`tel:${phone}`}>{phone}</a></li>}
    </ul>
  ) : (
    <p className="cat-note">
      {contactsWithheld ? __('Your role does not show contact details.', 'minpin') : __('No contact details.', 'minpin')}
    </p>
  );

  return (
    <Page
      title={customer.name}
      subtitle={sinceLabel}
      breadcrumbs={[
        { label: __('Overview', 'minpin'), to: { module: 'home' } },
        { label: __('Customers', 'minpin'), to: { module: 'customers', view: 'list' } },
        { label: customer.name },
      ]}
      secondaryActions={editable ? [{ id: 'edit', label: __('Edit', 'minpin'), icon: <IconEdit2 size={16} />, onClick: () => setEditing(true) }] : undefined}
      moreActions={moreActions}
      primaryActions={canBook && !customer.is_erased ? [{
        id: 'new-booking',
        label: __('New booking', 'minpin'),
        icon: <IconPlus size={14} />,
        onClick: () => setRoute({ module: 'bookings', view: 'new', entityId: null, params: { customer_id: String(customer.id) } }),
      }] : []}
    >
      {notErased.length > 0 && (
        <div className="set-note set-note--warn">
          <IconAlertTriangle size={16} />
          <div className="cat-removal__left">
            <p>{sprintf(/* translators: %s: names of add-ons. */ __('Not everything about this customer was erased. These add-ons still keep their data: %s.', 'minpin'), notErased.join(', '))}</p>
            <button type="button" className="btn btn--outline" onClick={() => setRemoving('erase')}>{__('Finish erasing…', 'minpin')}</button>
          </div>
        </div>
      )}
      {/* DOM order is the narrow order: who they are, their numbers, their bookings, the notes. */}
      <div className="cat-customer">
        <section className="cust-detail-grid__contact" aria-label={__('Contact', 'minpin')}>
          <span aria-hidden="true"><Avatar name={customer.name} size="lg" /></span>
          <div className="cust-contact">
            {contacts}
            {customer.wp_user_id ? <CustomerAccount userId={customer.wp_user_id} /> : null}
          </div>
        </section>
        <section className="cust-detail-grid__summary" aria-label={__('Summary', 'minpin')}>
          <dl className="cat-stats">
            <div>
              <dt>{__('Total bookings', 'minpin')}</dt>
              <dd className="tabular-nums">{customer.stats.total_bookings}</dd>
            </div>
            {/* Left out by the server for a viewer without minpin_read_payments. */}
            {customer.stats.total_spent !== undefined && (
              <div>
                <dt>{__('Total spent', 'minpin')}</dt>
                <dd className="tabular-nums"><MoneyDisplay amount={customer.stats.total_spent} currency={currency} /></dd>
              </div>
            )}
            <div>
              <dt>{__('Last booking', 'minpin')}</dt>
              <dd>
                {customer.stats.last_booking_gmt
                  ? formatSiteLongDate(customer.stats.last_booking_gmt, timezone, locale)
                  : '—'}
              </dd>
            </div>
          </dl>
        </section>
      </div>

      <div className={customer.notes !== undefined && !customer.is_erased ? 'cat-form' : undefined}>
        <section className="cust-detail-grid__bookings">
          <SectionCard
            title={__('Bookings', 'minpin')}
            actions={
              <span className="text-body text-ink-muted">
                {totalItems} {totalItems === 1 ? __('booking', 'minpin') : __('bookings', 'minpin')}
              </span>
            }
          >
            {bookingsLoading ? (
              <Skeleton label={__('Loading bookings', 'minpin')}><BookingRowsSkeleton /></Skeleton>
            ) : bookingsError ? (
              <p role="alert" className="text-body text-error-ink">{__("Couldn't load bookings.", 'minpin')}</p>
            ) : bookings.length === 0 ? (
              <p className="text-body text-ink-muted">{__('No bookings yet.', 'minpin')}</p>
            ) : (
              <>
                <div className="cust-bookings-table">
                  <table className="elv__table">
                    <thead>
                      <tr>
                        <th>{__('When', 'minpin')}</th>
                        <th>{__('Service & employee', 'minpin')}</th>
                        <th>{__('Amount', 'minpin')}</th>
                        <th>{__('Status', 'minpin')}</th>
                      </tr>
                    </thead>
                    <tbody>
                      {bookings.map((booking) => (
                        <CustomerBookingRow
                          key={booking.id}
                          booking={booking}
                          onClick={openBooking}
                          siteTimezone={timezone}
                          locale={locale}
                          href={buildHref({ module: 'bookings', view: 'detail', entityId: booking.id, params: {} })}
                        />
                      ))}
                    </tbody>
                  </table>
                </div>
                <div className="cust-bookings-cards">
                  {bookings.map((booking) => (
                    <BookingCard
                      key={booking.id}
                      booking={booking}
                      onClick={openBooking}
                      siteTimezone={timezone}
                      locale={locale}
                      selectable={false}
                      showCustomer={false}
                    />
                  ))}
                </div>
                <Pagination
                  page={page}
                  pageCount={totalPages}
                  totalItems={totalItems}
                  pageSize={PAGE_SIZE}
                  pageSizes={[PAGE_SIZE]}
                  onPageChange={setPage}
                  onPageSizeChange={() => { /* fixed page size for the customer's own bookings list */ }}
                />
              </>
            )}
          </SectionCard>
        </section>
        {/* The server leaves notes out for a branch manager. */}
        {customer.notes !== undefined && !customer.is_erased && (
          <aside className="cat-form__col" aria-label={__('Notes', 'minpin')}>
            <CustomerNotes customerId={customer.id} notes={customer.notes ?? ''} canEdit={canManage} />
          </aside>
        )}
      </div>
      {editable && editing && (
        <EditCustomerDialog
          customer={customer}
          onClose={() => setEditing(false)}
          canEditContacts={canPii && !contactsWithheld}
        />
      )}
      {removing && (
        <CustomerRemovalDialog
          customer={customer}
          mode={removing}
          onModeChange={setRemoving}
          onClose={() => setRemoving(null)}
          onDeleted={backToCustomers}
        />
      )}
    </Page>
  );
}
