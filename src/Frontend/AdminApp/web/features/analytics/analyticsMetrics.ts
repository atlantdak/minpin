// analyticsMetrics.ts — what the chart can show, and how each number is written.
import { __, sprintf } from '@wordpress/i18n';
import type { Analytics, AnalyticsNumbers } from '@core/schemas/analytics.schema';
import { centsToAmount } from '@core/format/money';
import { useMoneyFormatter } from '@web/components/ui/MoneyDisplay';
import { useSiteFormat } from '@web/features/overview/siteFormat';

export const METRICS = ['revenue', 'visits', 'utilization', 'customers', 'payments', 'coupons', 'discount'] as const;
export type Metric = (typeof METRICS)[number];
export type Kind = 'money' | 'count' | 'percent';

export const metricName = (metric: Metric): string => ({
  revenue: __('Revenue', 'minpin'),
  visits: __('Visits', 'minpin'),
  utilization: __('Utilization', 'minpin'),
  customers: __('Customers', 'minpin'),
  payments: __('Payments', 'minpin'),
  coupons: __('Coupon uses', 'minpin'),
  discount: __('Coupon discounts', 'minpin'),
})[metric];

export const metricKind = (metric: Metric): Kind =>
  (metric === 'revenue' || metric === 'discount' ? 'money' : metric === 'utilization' ? 'percent' : 'count');

export interface Series { name: string; values: Array<number | null> }

const sum = (rows: number[][], length: number): number[] =>
  Array.from({ length }, (_, i) => rows.reduce((total, row) => total + (row[i] ?? 0), 0));

/** Money in hundredths. Null when these numbers have no such metric. A currency without money reads zero. */
export function seriesOf(numbers: AnalyticsNumbers, metric: Metric, currency: string): Series[] | null {
  const { series, money } = numbers;
  const one = (values: Array<number | null> | null | undefined): Series[] | null => (values ? [{ name: metricName(metric), values }] : null);
  switch (metric) {
    case 'revenue':
    case 'discount':
      return money && one(money.find((m) => m.currency === currency)?.series[metric] ?? numbers.parts.map(() => 0));
    case 'visits': return one(sum(Object.values(series.statuses), numbers.parts.length));
    case 'utilization': return one(series.utilization);
    case 'customers': return [
      { name: __('New', 'minpin'), values: series.new_customers },
      { name: __('Returning', 'minpin'), values: series.returning_customers },
    ];
    case 'payments': return one(series.payments);
    default: return one(series.coupon_uses);
  }
}

/** The currencies of the period and of the one before, the site's own first. */
export function currenciesOf(data: Analytics | undefined, siteCurrency: string): string[] {
  const found = [...(data?.period.money ?? []), ...(data?.previous?.money ?? [])].map((m) => m.currency);
  const all = [...new Set(found)].sort((a, b) => Number(b === siteCurrency) - Number(a === siteCurrency) || a.localeCompare(b));
  return all.length > 0 ? all : [siteCurrency];
}

export function useNumberFormat(currency: string): (value: number | null | undefined, kind: Kind) => string {
  const money = useMoneyFormatter();
  const { locale } = useSiteFormat();
  return (value, kind) => {
    if (value === null || value === undefined) return '—';
    if (kind === 'money') return money(centsToAmount(value), currency);
    return new Intl.NumberFormat(locale, kind === 'percent'
      ? { style: 'percent', maximumFractionDigits: 1 }
      : {}).format(kind === 'percent' ? value / 100 : value);
  };
}

export interface Change { text: string; tone: 'up' | 'down' | 'plain' }

/** `good` — which way is better; `null` when neither is. Shares change in percentage points. */
export function changeOf(now: number | null, before: number | null | undefined, kind: Kind, good: 'up' | 'down' | null, locale: string): Change | null {
  if (now === null || before === null || before === undefined) return null;
  const difference = now - before;
  if (difference === 0) return { text: __('No change', 'minpin'), tone: 'plain' };
  const tone = good === null ? 'plain' : (difference > 0) === (good === 'up') ? 'up' : 'down';
  const signed = (value: number, options: Intl.NumberFormatOptions) => new Intl.NumberFormat(locale, { signDisplay: 'exceptZero', ...options }).format(value);
  if (kind === 'percent') {
    return { text: sprintf(/* translators: %s: a signed number of percentage points, e.g. "+2.5". */ __('%s pts', 'minpin'), signed(difference, { maximumFractionDigits: 1 })), tone };
  }
  // From nothing, or from a loss, there is no percentage to speak of.
  if (before <= 0) return { text: '', tone };
  const share = difference / before;
  return { text: signed(share, { style: 'percent', maximumFractionDigits: Math.abs(share) < 0.1 ? 1 : 0 }), tone };
}
