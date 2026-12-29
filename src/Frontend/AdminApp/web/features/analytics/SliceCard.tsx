// The same period by service, employee, location…: the largest as bars, all of them in the table.
import React, { useState } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import type { SliceRow } from '@core/schemas/analytics.schema';
import { useAnalyticsSlice, SLICES, type Slice } from '@/features/analytics/useAnalytics';
import { EntityListView, type Column } from '@web/components/patterns/EntityListView';
import { ErrorState } from '@web/components/feedback/ErrorState';
import { Segmented } from '@web/components/ui/Segmented';
import { WidgetCard } from '@web/features/overview/widgets/WidgetCard';
import { useSiteFormat } from '@web/features/overview/siteFormat';
import { useBuildHref } from '@web/router/RouterProvider';
import { changeOf, useNumberFormat, type Kind } from './analyticsMetrics';

const BARS = 8;
const ROWS = 10;

export const sliceName = (slice: Slice): string => ({
  service: __('By service', 'minpin'),
  employee: __('By employee', 'minpin'),
  location: __('By location', 'minpin'),
  status: __('By booking status', 'minpin'),
  source: __('By booking source', 'minpin'),
  coupon: __('By coupon', 'minpin'),
  gateway: __('By payment method', 'minpin'),
})[slice];

const leadName = (slice: Slice): string => ({
  service: __('Service', 'minpin'),
  employee: __('Employee', 'minpin'),
  location: __('Location', 'minpin'),
  status: __('Status', 'minpin'),
  source: __('Source', 'minpin'),
  coupon: __('Coupon', 'minpin'),
  gateway: __('Payment method', 'minpin'),
})[slice];

/** Slices whose row can become the filter of the whole screen. */
const FILTERS: readonly Slice[] = ['service', 'employee', 'location', 'status'];

interface Props {
  by: Slice;
  /** The period and the filters, for the server. */
  query: string;
  currency: string;
  /** Null for a viewer who may not read payments. */
  money: boolean;
  params: Record<string, string>;
  onSlice: (by: Slice) => void;
  onFilter: (name: Slice, key: string) => void;
  exportButton: React.ReactNode;
}

type Row = SliceRow & { id: string };

export function SliceCard({ by, query, currency, money, params, onSlice, onFilter, exportButton }: Props) {
  const { data, isLoading, isError, isPlaceholderData, refetch } = useAnalyticsSlice(by, query);
  const format = useNumberFormat(currency);
  const { locale } = useSiteFormat();
  const buildHref = useBuildHref();
  const [all, setAll] = useState(false);
  const [wanted, setWanted] = useState<'revenue' | 'count'>('revenue');

  const revenue = (row: SliceRow) => row.money?.find((m) => m.currency === currency)?.revenue ?? 0;
  const countOf = (row: SliceRow) => row.visits ?? row.coupon_uses ?? row.payments ?? 0;
  const measure = money ? wanted : 'count';
  const measured = measure === 'revenue' ? revenue : countOf;
  const kind: Kind = measure === 'revenue' ? 'money' : 'count';
  const countName = by === 'coupon' ? __('Coupon uses', 'minpin') : by === 'gateway' ? __('Payments', 'minpin') : __('Visits', 'minpin');

  const rows: Row[] = (data ?? []).map((row) => ({ ...row, id: row.key || 'none' })).sort((a, b) => measured(b) - measured(a));
  const top = rows.filter((row) => measured(row) > 0).slice(0, BARS);
  const most = Math.max(1, ...top.map(measured));
  const filters = (row: SliceRow) => FILTERS.includes(by) && row.key !== '' && row.key !== 'draft' && params[by] !== row.key;

  const withChange = (row: Row, value: number, before: number | null | undefined, as: Kind) => {
    const change = changeOf(value, before, as, 'up', locale);
    return (
      <span className="an-value">
        {format(value, as)}
        {change?.text && change.tone !== 'plain' && <small className={change.tone === 'up' ? 'text-success-ink' : 'text-error-ink'}>{change.text}</small>}
      </span>
    );
  };
  const some = (name: keyof SliceRow) => rows.some((row) => row[name] !== null);
  const hours = (minutes: number | null) => (minutes === null ? '—' : format(Math.round(minutes / 6) / 10, 'count'));
  const amount = (row: Row, name: 'received' | 'refunded' | 'discount') => format(row.money?.find((m) => m.currency === currency)?.[name] ?? 0, 'money');
  const columns: Column<Row>[] = [
    ...(money ? [{ key: 'revenue', label: __('Revenue', 'minpin'), render: (row: Row) => withChange(row, revenue(row), row.previous?.money && (row.previous.money.find((m) => m.currency === currency)?.revenue ?? 0), 'money') }] : []),
    ...(some('visits') ? [{ key: 'visits', label: __('Visits', 'minpin'), render: (row: Row) => (row.visits === null ? '—' : withChange(row, row.visits, row.previous?.visits, 'count')) }] : []),
    ...(some('coupon_uses') ? [{ key: 'uses', label: __('Coupon uses', 'minpin'), render: (row: Row) => format(row.coupon_uses, 'count') }] : []),
    ...(by === 'coupon' && money ? [{ key: 'discount', label: __('Coupon discounts', 'minpin'), render: (row: Row) => amount(row, 'discount') }] : []),
    ...(by === 'gateway' ? [
      { key: 'payments', label: __('Payments', 'minpin'), render: (row: Row) => format(row.payments, 'count') },
      { key: 'received', label: __('Received', 'minpin'), render: (row: Row) => amount(row, 'received') },
      { key: 'refunded', label: __('Refunded', 'minpin'), render: (row: Row) => amount(row, 'refunded') },
    ] : []),
    ...(some('utilization') ? [{ key: 'utilization', label: __('Utilization', 'minpin'), render: (row: Row) => format(row.utilization, 'percent') }] : []),
    ...(some('booked_minutes') ? [{ key: 'hours', label: __('Booked hours', 'minpin'), render: (row: Row) => hours(row.booked_minutes) }] : []),
    ...(some('cancelled_rate') ? [
      { key: 'cancelled', label: __('Cancellations', 'minpin'), render: (row: Row) => format(row.cancelled_rate, 'percent') },
      { key: 'no-show', label: __('No-shows', 'minpin'), render: (row: Row) => format(row.no_show_rate, 'percent') },
    ] : []),
  ];

  return (
    <WidgetCard
      title={__('Compare', 'minpin')}
      action={(
        <div className="an-tools">
          <label>
            <span className="sr-only">{__('Break down', 'minpin')}</span>
            <select className="bk-select" value={by} onChange={(e) => { setAll(false); onSlice((e.target as HTMLSelectElement).value as Slice); }}>
              {SLICES.filter((s) => money || s !== 'gateway').map((s) => <option key={s} value={s}>{sliceName(s)}</option>)}
            </select>
          </label>
          {money && (
            <Segmented
              options={[{ id: 'revenue', label: __('Revenue', 'minpin') }, { id: 'count', label: countName }]}
              value={measure}
              onChange={(id) => setWanted(id as 'revenue' | 'count')}
              ariaLabel={__('Compare by', 'minpin')}
            />
          )}
          {exportButton}
        </div>
      )}
    >
      {isError ? (
        <ErrorState title={__('This table did not load', 'minpin')} onRetry={() => void refetch()} />
      ) : !isLoading && rows.length === 0 ? (
        <p className="ov-empty">{__('Nothing in this period. Choose other dates or clear the filters.', 'minpin')}</p>
      ) : (
        <div className="an-slice" data-stale={isPlaceholderData || undefined}>
          {top.length > 0 && (
            <ol className="an-bars" aria-label={sprintf(/* translators: 1: "Revenue" or "Visits", 2: "By service". */ __('%1$s, %2$s: the largest', 'minpin'), measure === 'revenue' ? __('Revenue', 'minpin') : countName, sliceName(by).toLowerCase())}>
              {top.map((row) => (
                <li key={row.id}>
                  <span className="an-bars__name">{row.label}</span>
                  <span className="an-bars__value">{format(measured(row), kind)}</span>
                  <span className="an-bar" aria-hidden="true"><span className="an-bar__fill" style={{ width: `${(measured(row) / most) * 100}%` }} /></span>
                </li>
              ))}
            </ol>
          )}
          <EntityListView<Row>
            columns={columns}
            leadLabel={leadName(by)}
            lead={(row) => ({
              title: row.label,
              href: filters(row) ? buildHref({ module: 'analytics', view: 'report', params: { ...params, [by]: row.key } }) : undefined,
            })}
            rows={all ? rows : rows.slice(0, ROWS)}
            total={rows.length}
            isLoading={isLoading}
            onRowClick={(row) => { if (filters(row)) onFilter(by, row.key); }}
          />
          {rows.length > ROWS && (
            <button type="button" className="btn btn--subtle an-slice__all" aria-expanded={all} onClick={() => setAll(!all)}>
              {all ? __('Show fewer', 'minpin') : sprintf(/* translators: %d: number of rows. */ __('Show all %d', 'minpin'), rows.length)}
            </button>
          )}
        </div>
      )}
    </WidgetCard>
  );
}
