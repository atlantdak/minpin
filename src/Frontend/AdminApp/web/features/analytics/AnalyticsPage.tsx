// Analytics: one row of filters, the key numbers, one number over time, and the same period taken apart.
import React from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import { SLICES, useAnalytics, type Slice } from '@/features/analytics/useAnalytics';
import { exportCsv } from '@core/csv/exportCsv';
import { BookingStatusEnum } from '@core/schemas/booking.schema';
import type { AnalyticsGroup } from '@core/schemas/analytics.schema';
import { Page } from '@web/components/layout/Page';
import { ErrorState } from '@web/components/feedback/ErrorState';
import { bookingStatusLabel } from '@web/components/ui/bookingStatusTone';
import { useCsvExport } from '@web/files/useCsvExport';
import { useBootPayload } from '@web/providers/BootProvider';
import { useRestClient } from '@web/providers/RestClientProvider';
import { useRoute, useSetRoute } from '@web/router/RouterProvider';
import { currenciesOf, METRICS, seriesOf, type Metric } from './analyticsMetrics';
import { DEFAULT_PERIOD, defaultGroup, formatDays, groupsFor, isPeriod, periodDays, PERIODS, type Period } from './analyticsPeriod';
import { MetricTiles } from './MetricTiles';
import { SliceCard } from './SliceCard';
import { StatusCard } from './StatusCard';
import { TrendCard } from './TrendCard';

const periodName = (period: Period): string => ({
  today: __('Today', 'minpin'),
  yesterday: __('Yesterday', 'minpin'),
  '7d': __('Last 7 days', 'minpin'),
  'last-week': __('Last week', 'minpin'),
  '30d': __('Last 30 days', 'minpin'),
  month: __('This month', 'minpin'),
  'last-month': __('Last month', 'minpin'),
  'last-quarter': __('Last quarter', 'minpin'),
  year: __('This year', 'minpin'),
  'last-year': __('Last year', 'minpin'),
  custom: __('Custom dates', 'minpin'),
})[period];

const groupName = (group: AnalyticsGroup): string => ({
  hour: __('By hour', 'minpin'),
  day: __('By day', 'minpin'),
  week: __('By week', 'minpin'),
  month: __('By month', 'minpin'),
  quarter: __('By quarter', 'minpin'),
  year: __('By year', 'minpin'),
})[group];

const FILTERS = ['service', 'employee', 'location', 'status'] as const;

export function AnalyticsPage() {
  const { env, settingsSummary } = useBootPayload();
  const timeZone = env.timezone || 'UTC';
  const locale = env.localeBcp47 ?? 'en-US';
  const params = useRoute()?.params ?? {};
  const setRoute = useSetRoute();
  const client = useRestClient();

  const period: Period = isPeriod(params.period) ? params.period : DEFAULT_PERIOD;
  const chosen = periodDays(period, params, timeZone, new Date(), settingsSummary.startOfWeek ?? 1);
  // Until both days are typed the numbers of the ready period stay on screen.
  const days = chosen ?? periodDays(DEFAULT_PERIOD, {}, timeZone, new Date(), 1)!;
  const groups = groupsFor(days);
  const group = groups.find((g) => g === params.group) ?? defaultGroup(days);
  const compare = params.compare !== 'no';
  const by: Slice = SLICES.find((s) => s === params.by) ?? 'service';

  const query = new URLSearchParams({ from: days.from, to: days.to, group, compare: compare ? '1' : '0' });
  for (const name of FILTERS) if (params[name]) query.set(name, params[name]);
  const filters = query.toString();

  const { data, isError, error, isPlaceholderData, refetch } = useAnalytics(filters);
  const money = data ? data.period.money !== null : true;
  const currencies = currenciesOf(data, settingsSummary.currency ?? 'USD');
  const currency = currencies.find((c) => c === params.currency) ?? currencies[0]!;
  const asked: Metric = METRICS.find((m) => m === params.show) ?? 'revenue';
  const metric: Metric = data && seriesOf(data.period, asked, currency) === null ? 'visits' : asked;

  function go(patch: Record<string, string | undefined>): void {
    setRoute({ params: Object.fromEntries(Object.entries({ ...params, ...patch }).filter((entry): entry is [string, string] => !!entry[1])) });
  }

  function choosePeriod(next: string): void {
    // Custom dates start from the ones on screen.
    go(next === 'custom' ? { period: next, from: days.from, to: days.to } : { period: next, from: undefined, to: undefined, group: undefined });
  }

  const texts = {
    done: (count: number) => sprintf(_n('%d row exported.', '%d rows exported.', count, 'minpin'), count),
    failed: __('The table wasn’t exported and no file was saved. Try again.', 'minpin'),
  };
  const slice: Slice = by === 'gateway' && !money ? 'service' : by;
  const file = (table: 'time' | Slice) => (signal: AbortSignal) => exportCsv(client, '/reports/analytics/export', `by=${table}&${filters}`, signal);
  const fileName = (table: 'time' | Slice) => () => `analytics-${table}-${days.from}-${days.to}.csv`;
  const timeExport = useCsvExport(file('time'), fileName('time'), texts, !data);
  const sliceExport = useCsvExport(file(slice), fileName(slice), texts, !data);
  const exportButton = ({ label, icon, onClick, disabled }: typeof timeExport) => (
    <button type="button" className="btn btn--outline" disabled={disabled} onClick={onClick}>{icon}{label}</button>
  );

  const select = (name: string, label: string, value: string, options: Array<[value: string, text: string]>, onChange = (next: string) => go({ [name]: next })) => (
    <label className="pay-filter">
      <span className="sr-only">{label}</span>
      <select className="bk-select" value={value} onChange={(e) => onChange((e.target as HTMLSelectElement).value)}>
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
  /** Only what has visits in the period; nothing to choose from is no field. */
  const entity = (name: 'service' | 'employee' | 'location', label: string, every: string) => {
    const options = data?.options[name] ?? [];
    const value = params[name] ?? '';
    if (options.length < 2 && !value) return null;
    const missing: Array<[string, string]> = value && !options.some((o) => String(o.id) === value)
      ? [[value, sprintf(/* translators: %s: number of a record. */ __('#%s, no visits', 'minpin'), value)]]
      : [];
    return select(name, label, value, [['', every], ...missing, ...options.map((o): [string, string] => [String(o.id), o.label])]);
  };

  const against = data?.previous ? formatDays(data.previous, locale) : null;
  const narrowed = FILTERS.some((name) => params[name]);

  return (
    <Page
      title={__('Analytics', 'minpin')}
      subtitle={against
        ? sprintf(/* translators: 1: dates, 2: dates of the period before. */ __('%1$s, compared with %2$s', 'minpin'), formatDays(days, locale), against)
        : formatDays(days, locale)}
      breadcrumbs={[{ label: __('Overview', 'minpin'), to: { module: 'home' } }, { label: __('Analytics', 'minpin') }]}
      toolbar={(
        <div className="pay-filters" role="group" aria-label={__('Filters', 'minpin')}>
          {select('period', __('Period', 'minpin'), period, PERIODS.map((p) => [p, periodName(p)]), choosePeriod)}
          {period === 'custom' && day('from', __('From', 'minpin'))}
          {period === 'custom' && day('to', __('To', 'minpin'))}
          {select('group', __('Group by', 'minpin'), group, groups.map((g) => [g, groupName(g)]))}
          {select('compare', __('Comparison', 'minpin'), compare ? '' : 'no', [['', __('With comparison', 'minpin')], ['no', __('No comparison', 'minpin')]])}
          {entity('service', __('Service', 'minpin'), __('All services', 'minpin'))}
          {entity('employee', __('Employee', 'minpin'), __('All employees', 'minpin'))}
          {entity('location', __('Location', 'minpin'), __('All locations', 'minpin'))}
          {select('status', __('Status', 'minpin'), params.status ?? '', [
            ['', __('All statuses', 'minpin')],
            ...BookingStatusEnum.options.filter((s) => s !== 'draft').map((s): [string, string] => [s, bookingStatusLabel(s)]),
          ])}
          {money && currencies.length > 1 && select('currency', __('Currency', 'minpin'), currency, currencies.map((c) => [c, c]))}
          {narrowed && (
            <button type="button" className="btn btn--subtle" onClick={() => go(Object.fromEntries(FILTERS.map((name) => [name, undefined])))}>
              {__('Clear filters', 'minpin')}
            </button>
          )}
        </div>
      )}
    >
      {period === 'custom' && chosen === null && (
        <p role="status" className="an-hint">{__('Choose both dates, the last one not before the first.', 'minpin')}</p>
      )}
      {isError ? (
        <ErrorState
          title={__('The analytics did not load', 'minpin')}
          message={error instanceof Error ? error.message : undefined}
          onRetry={() => void refetch()}
        />
      ) : (
        <div className="an-page" data-stale={isPlaceholderData || undefined} aria-busy={!data || isPlaceholderData}>
          <MetricTiles data={data} currency={currency} />
          <TrendCard data={data} metric={metric} currency={currency} onMetric={(show) => go({ show })} exportButton={exportButton(timeExport)} />
          {data && !params.status && <StatusCard data={data} currency={currency} />}
          <SliceCard
            by={slice}
            query={filters}
            currency={currency}
            money={money}
            params={params}
            onSlice={(next) => go({ by: next })}
            onFilter={(name, key) => go({ [name]: key })}
            exportButton={exportButton(sliceExport)}
          />
        </div>
      )}
    </Page>
  );
}
