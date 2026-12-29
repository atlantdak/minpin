// One number over time beside its table. Bars are the period, the grey line the period before.
import React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import {
  Chart as ChartJS, BarController, BarElement, CategoryScale, Legend, LinearScale, LineController, LineElement, PointElement, Tooltip,
} from 'chart.js';
import { Chart } from 'react-chartjs-2';
import type { Analytics } from '@core/schemas/analytics.schema';
import { WidgetCard } from '@web/features/overview/widgets/WidgetCard';
import { useSiteFormat } from '@web/features/overview/siteFormat';
import { useMediaQuery } from '@web/hooks/useMediaQuery';
import { useThemeTokens } from '@web/hooks/useThemeTokens';
import { formatDays, formatPart } from './analyticsPeriod';
import { metricKind, metricName, METRICS, seriesOf, useNumberFormat, type Metric } from './analyticsMetrics';
import { InfoTip } from './InfoTip';

ChartJS.register(BarController, BarElement, CategoryScale, Legend, LinearScale, LineController, LineElement, PointElement, Tooltip);

// Green and violet stay apart for every kind of colour vision, in both themes.
const TOKENS = ['--brand-mark', '--cat-violet-mark', '--text-muted', '--text-faint', '--line-soft', '--surface', '--tip-bg', '--tip-fg'] as const;

interface Props {
  data: Analytics | undefined;
  metric: Metric;
  currency: string;
  onMetric: (metric: Metric) => void;
  exportButton: React.ReactNode;
}

export function TrendCard({ data, metric, currency, onMetric, exportButton }: Props) {
  const t = useThemeTokens(TOKENS);
  const wide = useMediaQuery('(min-width: 1001px)');
  const { locale } = useSiteFormat();
  const format = useNumberFormat(currency);
  const kind = metricKind(metric);
  const now = data?.period;
  const series = now ? seriesOf(now, metric, currency) : null;
  // Two parts of a whole and the period before would be three things in one picture.
  const before = data?.previous && series?.length === 1 ? seriesOf(data.previous, metric, currency)?.[0]?.values ?? null : null;
  const empty = !series?.some((s) => s.values.some(Boolean)) && !before?.some(Boolean);
  const beforeName = data?.previous ? formatDays(data.previous, locale) : '';
  const available = METRICS.filter((m) => !now || seriesOf(now, m, currency) !== null);
  const scale = (value: number | null | undefined) => (value === null || value === undefined ? null : kind === 'money' ? value / 100 : value);
  const compact = new Intl.NumberFormat(locale, { notation: 'compact', maximumFractionDigits: 1 });

  const colours = [t['--brand-mark'], t['--cat-violet-mark']];
  const chart = now && series ? {
    labels: now.parts.map((part) => formatPart(part, now.group, locale)),
    datasets: [
      ...(before ? [{
        type: 'line' as const,
        label: beforeName,
        data: now.parts.map((_, i) => scale(before[i])),
        borderColor: t['--text-faint'],
        backgroundColor: t['--text-faint'],
        borderWidth: 2,
        pointRadius: now.parts.length === 1 ? 5 : 0,
        pointHitRadius: 12,
        tension: 0,
      }] : []),
      ...series.map((s, i) => ({
        type: 'bar' as const,
        label: series.length === 1 ? formatDays(now, locale) : s.name,
        data: s.values.map(scale),
        backgroundColor: colours[i],
        // The gap between the parts of one bar.
        borderColor: t['--surface'],
        borderWidth: i > 0 ? { bottom: 2 } : 0,
        borderRadius: { topLeft: 4, topRight: 4 },
        maxBarThickness: 24,
        categoryPercentage: 0.8,
        stack: 'now',
      })),
    ],
  } : null;
  const options = {
    responsive: true,
    maintainAspectRatio: false,
    interaction: { mode: 'index' as const, intersect: false },
    plugins: {
      legend: {
        display: (chart?.datasets.length ?? 0) > 1,
        position: 'bottom' as const,
        // The period first, the one before after it; the line is listed first to lie over the bars.
        reverse: before !== null,
        labels: { color: t['--text-muted'], boxWidth: 12, boxHeight: 3 },
      },
      tooltip: {
        backgroundColor: t['--tip-bg'],
        titleColor: t['--tip-fg'],
        bodyColor: t['--tip-fg'],
        callbacks: {
          title: (items: Array<{ dataIndex: number }>) => (now && items[0] ? formatPart(now.parts[items[0].dataIndex]!, now.group, locale, true) : ''),
          label: (item: { dataset: { label?: string }; parsed: { y: number | null } }) => {
            const value = item.parsed.y === null ? null : kind === 'money' ? Math.round(item.parsed.y * 100) : item.parsed.y;
            return `${format(value, kind)}  ${item.dataset.label ?? ''}`;
          },
        },
      },
    },
    scales: {
      x: { stacked: true, grid: { display: false }, ticks: { color: t['--text-muted'], maxRotation: 0, autoSkipPadding: 16 } },
      y: {
        stacked: true,
        beginAtZero: true,
        grid: { color: t['--line-soft'] },
        border: { display: false },
        ticks: {
          color: t['--text-muted'],
          maxTicksLimit: 6,
          ...(kind === 'count' ? { precision: 0 } : {}),
          callback: (v: number | string) => (kind === 'percent' ? format(Number(v), 'percent') : compact.format(Number(v))),
        },
      },
    },
  };

  const table = now && series && (
    <div className="an-trend__table" tabIndex={0} role="region" aria-label={sprintf(/* translators: %s: name of a number. */ __('%s by date, table', 'minpin'), metricName(metric))}>
      <table className="an-table">
        <thead>
          <tr>
            <th scope="col">{__('Date', 'minpin')}</th>
            {series.map((s) => <th key={s.name} scope="col">{s.name}</th>)}
            {before && <th scope="col">{__('Period before', 'minpin')}</th>}
          </tr>
        </thead>
        <tbody>
          {now.parts.map((part, i) => (
            <tr key={part.from}>
              <th scope="row">{formatPart(part, now.group, locale, true)}</th>
              {series.map((s) => <td key={s.name}>{format(s.values[i], kind)}</td>)}
              {before && <td className="an-table__quiet">{format(before[i], kind)}</td>}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
  const means = data?.definitions[metric];

  return (
    <WidgetCard
      title={__('Over time', 'minpin')}
      subtitle={now && formatDays(now, locale)}
      action={(
        <div className="an-tools">
          <label>
            <span className="sr-only">{__('Number on the chart', 'minpin')}</span>
            <select className="bk-select" value={metric} onChange={(e) => onMetric((e.target as HTMLSelectElement).value as Metric)}>
              {available.map((m) => <option key={m} value={m}>{metricName(m)}{metricKind(m) === 'money' ? `, ${currency}` : ''}</option>)}
            </select>
          </label>
          {means && <InfoTip name={metricName(metric)}>{means}</InfoTip>}
          {exportButton}
        </div>
      )}
    >
      {!data ? <div className="sk-block an-trend__sk" role="status" aria-label={__('Loading…', 'minpin')} /> : empty ? (
        <p className="ov-empty">{__('Nothing in this period. Choose other dates or clear the filters.', 'minpin')}</p>
      ) : (
        <div className="an-trend">
          <div className="an-trend__plot">
            {chart && (
              <Chart
                type="bar"
                data={chart}
                options={options}
                role="img"
                aria-label={sprintf(/* translators: 1: name of a number, 2: dates. */ __('%1$s by date, %2$s. The table has the same numbers.', 'minpin'), metricName(metric), formatDays(data.period, locale))}
              />
            )}
          </div>
          {wide ? table : (
            <details className="an-trend__more">
              <summary>{__('Show as a table', 'minpin')}</summary>
              {table}
            </details>
          )}
        </div>
      )}
    </WidgetCard>
  );
}
