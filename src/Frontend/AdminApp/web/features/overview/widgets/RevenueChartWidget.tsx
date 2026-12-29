// src/Frontend/AdminApp/web/features/overview/widgets/RevenueChartWidget.tsx
import React, { useState } from 'react';
import { useDelayedFlag } from '@web/hooks/useDelayedFlag';
import { __, sprintf } from '@wordpress/i18n';
import { useSiteFormat } from '../siteFormat';
import { formatMoney } from '@core/format/money';
import { useOptionalBootPayload } from '@web/providers/BootProvider';
import {
  Chart as ChartJS,
  CategoryScale, LinearScale, PointElement, LineElement,
  Title, Tooltip, Filler, Legend,
} from 'chart.js';
import { Line } from 'react-chartjs-2';
import { WidgetCard } from './WidgetCard';
import { useThemeTokens, withAlpha } from '@web/hooks/useThemeTokens';
import type { RevenuePoint } from '../mockData';
import { Segmented } from '@web/components/ui/Segmented';
import { useRevenue30 } from '@core/queries/useOverview';
import { useRestClient } from '@web/providers/RestClientProvider';
import { weekChange } from '../kpiTiles';

ChartJS.register(CategoryScale, LinearScale, PointElement, LineElement, Title, Tooltip, Filler, Legend);

const CHART_TOKENS = [
  '--brand-mark',
  '--chart-area-op',
  '--text-muted',
  '--line-soft',
  '--tip-bg',
  '--tip-fg',
] as const;

/** `iso` is a calendar date (Y-m-d) already in the site zone: read and print it as UTC so no zone shifts the day. */
function formatLabel(iso: string, locale: string, long: boolean): string {
  return new Date(iso + 'T00:00:00Z').toLocaleDateString(
    locale,
    long ? { month: 'short', day: 'numeric', timeZone: 'UTC' } : { weekday: 'short', timeZone: 'UTC' },
  );
}

/**
 * Axis label in the site's currency, as set in Settings (symbol, its position,
 * separators) — not a hard-coded "$". Whole amounts drop the cents: "$300", not
 * "$300.00", on every gridline.
 */
function useAxisMoney(): (value: number) => string {
  const s = useOptionalBootPayload()?.settingsSummary ?? {};
  return (value) => formatMoney(value, {
    symbol: typeof s.currencySymbol === 'string' ? s.currencySymbol : '',
    position: typeof s.currencyPosition === 'string' ? s.currencyPosition : 'before',
    decimals: Number.isInteger(value) ? 0 : (typeof s.decimals === 'number' ? s.decimals : 2),
    decimalSeparator: typeof s.decimalSeparator === 'string' ? s.decimalSeparator : '.',
    thousandSeparator: typeof s.thousandSeparator === 'string' ? s.thousandSeparator : ',',
  });
}

type Range = '7' | '30';
const RANGES = [
  { id: '7', label: __('7 days', 'minpin') },
  { id: '30', label: __('30 days', 'minpin') },
];

const TONES = { up: 'text-success-ink', down: 'text-error-ink', warn: 'text-warning-ink', plain: 'text-ink-muted' };

/** `previous` — the week before, null when the viewer or the server does not have it. */
export function RevenueChartWidget({ points: week, previous = null }: { points: RevenuePoint[]; previous?: number | null }) {
  const [range, setRange] = useState<Range>('7');
  const month = useRevenue30(useRestClient(), range === '30');
  // The week stays on the screen until the month arrives.
  const loading = range === '30' && month.isLoading;
  const long = range === '30' && !loading;
  const dimmed = useDelayedFlag(loading);
  const points = long ? month.data ?? [] : week;
  const failed = long && month.isError;
  // Chart.js рисует в <canvas>, куда каскад не достаёт: цвета приходят
  // строками, и литерал остался бы светлым в тёмной теме.
  const t = useThemeTokens(CHART_TOKENS);
  const { locale } = useSiteFormat();
  const axisMoney = useAxisMoney();
  const empty = points.every((p) => !p.revenue);
  const total = points.reduce((sum, p) => sum + p.revenue, 0);
  const change = !long && previous !== null ? weekChange(total, previous) : null;
  const labels = points.map((p) => formatLabel(p.date, locale, long));
  const period = long ? __('Last 30 days', 'minpin') : __('Last 7 days', 'minpin');
  const best = points.reduce<RevenuePoint | null>((top, p) => (p.revenue > (top?.revenue ?? 0) ? p : top), null);
  const summary = best
    ? sprintf(
      /* translators: 1: period, 2: total, 3: best day's amount, 4: best day. */
      __('Revenue, %1$s: %2$s in total. The best day is %4$s with %3$s.', 'minpin'),
      period, axisMoney(total), axisMoney(best.revenue), formatLabel(best.date, locale, true),
    )
    : '';
  const data = {
    labels,
    datasets: [
      {
        label: __('Revenue', 'minpin'),
        data: points.map((p) => p.revenue),
        borderColor: t['--brand-mark'],
        backgroundColor: withAlpha(t['--brand-mark'], t['--chart-area-op'] || 0.13),
        fill: true,
        tension: 0.35,
        pointRadius: long ? 0 : 3,
        pointHitRadius: 12,
        pointBackgroundColor: t['--brand-mark'],
        borderWidth: 2,
      },
    ],
  };
  const options = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
      legend: { display: false },
      tooltip: {
        intersect: false,
        mode: 'index' as const,
        callbacks: { label: (c: { parsed: { y: number | null } }) => axisMoney(c.parsed.y ?? 0) },
        backgroundColor: t['--tip-bg'],
        titleColor: t['--tip-fg'],
        bodyColor: t['--tip-fg'],
      },
    },
    scales: {
      x: { grid: { display: false }, ticks: { color: t['--text-muted'], maxRotation: 0, autoSkipPadding: 16 } },
      y: {
        beginAtZero: true,
        grid: { color: t['--line-soft'] },
        // До шести подписей: Chart.js сам выберет круглый шаг (0–500 через 100),
        // а не десять линий через 50.
        ticks: { color: t['--text-muted'], maxTicksLimit: 6, callback: (v: number | string) => axisMoney(Number(v)) },
      },
    },
  };
  return (
    <WidgetCard
      title={__('Revenue', 'minpin')}
      subtitle={period}
      bodyClassName="ov-card__body ov-revenue"
      action={<Segmented options={RANGES} value={range} onChange={(id) => setRange(id as Range)} ariaLabel={__('Period', 'minpin')} />}
    >
      {!failed && (
        <p className="ov-total">
          <span className="ov-total__num">{axisMoney(total)}</span>
          {change?.note && <span className={`ov-total__note ${TONES[change.tone]}`}>{change.note}</span>}
        </p>
      )}
      {/* Ни одной оплаты за период: вместо оси $0–$1 с шагом $0.1 — одна строка. */}
      <div className={`revenue-chart__plot${empty ? ' revenue-chart__plot--empty' : ''}${dimmed ? ' is-dimmed' : ''}`} aria-busy={loading || undefined}>
        {failed && <p className="revenue-chart__empty" role="alert">{__('The 30-day revenue did not load. Switch to 7 days or try again later.', 'minpin')}</p>}
        {!failed && empty && (
          <p className="revenue-chart__empty">
            {long ? __('No revenue in the last 30 days', 'minpin') : __('No revenue in the last 7 days', 'minpin')}
          </p>
        )}
        {!failed && !empty && <Line data={data} options={options} role="img" aria-label={summary} />}
      </div>
      {!failed && !empty && (
        // The picture's numbers for a screen reader: every day, one row each.
        <div className="visually-hidden">
          <table>
            <caption>{sprintf(/* translators: %s: period. */ __('Revenue by day, %s', 'minpin'), period)}</caption>
            <thead><tr><th scope="col">{__('Day', 'minpin')}</th><th scope="col">{__('Revenue', 'minpin')}</th></tr></thead>
            <tbody>
              {points.map((p) => <tr key={p.date}><th scope="row">{formatLabel(p.date, locale, true)}</th><td>{axisMoney(p.revenue)}</td></tr>)}
            </tbody>
          </table>
        </div>
      )}
    </WidgetCard>
  );
}
