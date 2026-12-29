// Every payment of the site. Reading only: refunds are made in the booking, where a row leads.
import React, { useState } from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Page } from '@web/components/layout/Page';
import { LoadError } from '@web/components/feedback/LoadError';
import { EntityListView, type Column } from '@web/components/patterns/EntityListView';
import { Pagination } from '@web/components/patterns/Pagination';
import { EmptyState } from '@web/components/feedback/EmptyState';
import { Badge } from '@web/components/ui/Badge';
import { MoneyDisplay } from '@web/components/ui/MoneyDisplay';
import { IconDownload } from '@web/components/ui/Icons';
import { useOptionalAppNotices } from '@web/providers/NoticesProvider';
import { useBootPayload } from '@web/providers/BootProvider';
import { useRestClient } from '@web/providers/RestClientProvider';
import { useBuildHref, useRoute, useSetRoute } from '@web/router/RouterProvider';
import { BookingsSearchField } from '@web/features/bookings/filters/BookingsSearchField';
import { siteToday } from '@web/features/bookings/filters/bookingDateRange';
import { usePaymentMethodLabel, paymentStatusBadge } from '@web/features/bookings/PaymentCard';
import { exportCsv } from '@core/csv/exportCsv';
import { useCsvExport } from '@web/files/useCsvExport';
import { moneyToCents } from '@core/format/money';
import { paymentQuery, usePayments, usePaymentSummary } from '@/features/payments/usePayments';
import { PaymentStatusEnum } from '@core/schemas/payment.schema';
import type { PaymentFilters, PaymentListItem } from '@core/schemas/paymentList.schema';
import { formatSiteLongDate } from '@core/time/siteTime';
import { PaymentTotals } from './PaymentTotals';
import { DEFAULT_PERIOD, isPeriod, periodRange, PERIODS, type Period } from './paymentPeriod';
import { siteClock } from '@core/time/siteClock';

const SORTS = ['date-desc', 'date-asc', 'amount-desc', 'amount-asc', 'refunded-desc', 'customer-asc'] as const;
type Sort = (typeof SORTS)[number];

const periodName = (period: Period): string => ({
  month: __('This month', 'minpin'),
  'last-month': __('Last month', 'minpin'),
  '30d': __('Last 30 days', 'minpin'),
  year: __('This year', 'minpin'),
  all: __('All time', 'minpin'),
  custom: __('Custom dates', 'minpin'),
})[period];

const sortName = (sort: Sort): string => ({
  'date-desc': __('Newest first', 'minpin'),
  'date-asc': __('Oldest first', 'minpin'),
  'amount-desc': __('Largest amount', 'minpin'),
  'amount-asc': __('Smallest amount', 'minpin'),
  'refunded-desc': __('Most refunded', 'minpin'),
  'customer-asc': __('Customer A–Z', 'minpin'),
})[sort];

export function PaymentsPage() {
  const { env, settingsSummary } = useBootPayload();
  const timeZone = env.timezone || 'UTC';
  const locale = env.localeBcp47 ?? 'en-US';
  const paymentMethodLabel = usePaymentMethodLabel();
  const params = useRoute()?.params ?? {};
  const setRoute = useSetRoute();
  const buildHref = useBuildHref();
  const client = useRestClient();
  const notices = useOptionalAppNotices();
  const [perPage, setPerPage] = useState(25);

  const period: Period = isPeriod(params.period) ? params.period : DEFAULT_PERIOD;
  const sort: Sort = SORTS.find((s) => s === params.sort) ?? SORTS[0];
  const [orderby, order] = sort.split('-') as [string, string];
  const page = Math.max(1, Number(params.paged) || 1);
  const filters: PaymentFilters = {
    search: params.search || undefined,
    gateway: params.method || undefined,
    status: PaymentStatusEnum.options.find((s) => s === params.status),
    ...periodRange(period, { from: params.from || undefined, to: params.to || undefined }, timeZone, new Date()),
  };

  const { data, isLoading, isError, error, isFetching, refetch } = usePayments(filters, orderby, order, page, perPage);
  const summary = usePaymentSummary(filters);
  const total = data?.totalItems ?? 0;
  const narrowed = Boolean(filters.search || filters.gateway || filters.status);

  /** Every change but the page's own starts from the first page. */
  function go(patch: Record<string, string | undefined>): void {
    const { paged: _paged, ...rest } = params;
    setRoute({ params: Object.fromEntries(Object.entries({ ...rest, ...patch }).filter((entry): entry is [string, string] => !!entry[1])) });
  }
  const clear = () => go({ search: undefined, method: undefined, status: undefined });

  const exportAction = useCsvExport(
    (signal) => exportCsv(client, '/payments/export', paymentQuery(filters), signal),
    () => `payments-${siteToday(timeZone, new Date())}.csv`,
    {
      done: (count) => sprintf(_n('%d payment exported.', '%d payments exported.', count, 'minpin'), count),
      failed: __('The payments weren’t exported and no file was saved. Try again.', 'minpin'),
    },
    isError || total === 0,
  );

  const when = (p: PaymentListItem) => {
    const at = p.date_processed_gmt ?? p.date_created_gmt;
    return at ? (
      <time dateTime={at} className="pay-when">
        <span>{formatSiteLongDate(at, timeZone, locale)}</span>
        <span className="pay-when__time">{siteClock(at, timeZone)}</span>
      </time>
    ) : '—';
  };
  const columns: Column<PaymentListItem>[] = [
    { key: 'date', label: __('Date', 'minpin'), render: when },
    { key: 'method', label: __('Payment method', 'minpin'), render: (p) => paymentMethodLabel(p.gateway) },
    { key: 'amount', label: __('Amount', 'minpin'), render: (p) => <span className="cat-strong"><MoneyDisplay amount={p.amount} currency={p.currency} /></span> },
    { key: 'refunded', label: __('Refunds', 'minpin'), render: (p) => (moneyToCents(p.refunded) > 0 ? <MoneyDisplay amount={p.refunded} currency={p.currency} /> : '—') },
    {
      key: 'status',
      label: __('Status', 'minpin'),
      card: 'badge',
      render: (p) => {
        const { label, tone } = paymentStatusBadge(p.status);
        return (
          <span className="pay-status">
            <Badge tone={tone} withDot>{label}</Badge>
            {p.is_test && <Badge>{__('Test', 'minpin')}</Badge>}
          </span>
        );
      },
    },
  ];

  const select = (name: string, label: string, value: string, options: [value: string, text: string][]) => (
    <label className="pay-filter">
      <span className="sr-only">{label}</span>
      <select className="bk-select" value={value} onChange={(e) => go({ [name]: (e.target as HTMLSelectElement).value || undefined })}>
        {options.map(([id, text]) => <option key={id} value={id}>{text}</option>)}
      </select>
    </label>
  );
  const day = (name: 'from' | 'to', label: string) => (
    <label className="pay-filter">
      <span className="pay-filter__label">{label}</span>
      <input
        type="date"
        className="bk-input"
        value={params[name] ?? ''}
        min={name === 'to' ? params.from : undefined}
        max={name === 'from' ? params.to : undefined}
        onChange={(e) => go({ [name]: (e.target as HTMLInputElement).value || undefined })}
      />
    </label>
  );
  // A method from the address that no payment has (yet) still has to show in its field.
  const methods = [...new Set([...(summary.data?.gateways ?? []), ...(filters.gateway ? [filters.gateway] : [])])];

  const empty = narrowed ? (
    <EmptyState
      pose="think"
      title={__('Nothing found', 'minpin')}
      description={__('No payments of this period match the search and filters.', 'minpin')}
      actions={[{ label: __('Clear filters', 'minpin'), onClick: clear, variant: 'outline' }]}
    />
  ) : period !== 'all' ? (
    <EmptyState
      pose="think"
      title={__('No payments in this period', 'minpin')}
      description={__('Choose other dates or look at all payments.', 'minpin')}
      actions={[{ label: __('Show all time', 'minpin'), onClick: () => go({ period: 'all', from: undefined, to: undefined }), variant: 'outline' }]}
    />
  ) : (
    <EmptyState
      pose="wave"
      title={__('No payments yet', 'minpin')}
      description={__('Payments of bookings show up here.', 'minpin')}
    />
  );

  return (
    <Page
      title={__('Payments', 'minpin')}
      subtitle={isLoading || isError ? undefined : sprintf(_n('%d payment', '%d payments', total, 'minpin'), total)}
      breadcrumbs={[{ label: __('Overview', 'minpin'), to: { module: 'home' } }, { label: __('Payments', 'minpin') }]}
      secondaryActions={[{ id: 'export-payments', ...exportAction }]}
      toolbar={(
        <div className="pay-filters" role="group" aria-label={__('Filters', 'minpin')}>
          <BookingsSearchField
            value={filters.search}
            label={__('Search payments', 'minpin')}
            placeholder={__('Customer, booking or transaction', 'minpin')}
            onChange={(search) => { if (search !== (params.search ?? '')) go({ search }); }}
          />
          {select('period', __('Period', 'minpin'), period, PERIODS.map((p) => [p, periodName(p)]))}
          {period === 'custom' && day('from', __('From', 'minpin'))}
          {period === 'custom' && day('to', __('To', 'minpin'))}
          {select('method', __('Payment method', 'minpin'), filters.gateway ?? '', [['', __('All methods', 'minpin')], ...methods.map((m): [string, string] => [m, paymentMethodLabel(m)])])}
          {select('status', __('Status', 'minpin'), filters.status ?? '', [['', __('All statuses', 'minpin')], ...PaymentStatusEnum.options.map((s): [string, string] => [s, paymentStatusBadge(s).label])])}
          {select('sort', __('Sort by', 'minpin'), sort, SORTS.map((s) => [s, sortName(s)]))}
        </div>
      )}
    >
      <PaymentTotals totals={summary.data?.totals} siteCurrency={settingsSummary.currency ?? 'USD'} period={periodName(period)} isError={summary.isError} />
      {isError ? (
        <LoadError error={error} onRetry={() => void refetch()} isRetrying={isFetching} />
      ) : (
        <div className="pay-list">
          <EntityListView<PaymentListItem>
            columns={columns}
            leadLabel={__('Customer', 'minpin')}
            lead={(p) => ({
              title: p.customer.name || __('No customer', 'minpin'),
              sub: p.booking_exists
                ? sprintf(__('Booking #%d', 'minpin'), p.booking_id)
                : sprintf(/* translators: %d: booking number. */ __('Booking #%d, deleted', 'minpin'), p.booking_id),
              href: p.booking_exists ? buildHref({ module: 'bookings', view: 'detail', entityId: p.booking_id, params: {} }) : undefined,
            })}
            rows={data?.items ?? []}
            total={total}
            isLoading={isLoading}
            emptyState={empty}
            onRowClick={(p) => { if (p.booking_exists) setRoute({ module: 'bookings', view: 'detail', entityId: p.booking_id, params: {} }); }}
          />
          {total > 0 && (
            <Pagination
              page={page}
              pageCount={data?.totalPages ?? 1}
              totalItems={total}
              pageSize={perPage}
              onPageChange={(next) => setRoute({ params: { ...params, paged: String(next) } })}
              onPageSizeChange={(size) => { setPerPage(size); go({}); }}
              timezoneLabel={timeZone}
            />
          )}
        </div>
      )}
    </Page>
  );
}
