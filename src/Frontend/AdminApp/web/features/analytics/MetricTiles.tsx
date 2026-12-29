import React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import type { Analytics, AnalyticsNumbers } from '@core/schemas/analytics.schema';
import { useSiteFormat } from '@web/features/overview/siteFormat';
import { changeOf, useNumberFormat, type Kind } from './analyticsMetrics';
import { InfoTip } from './InfoTip';

interface Tile {
  id: string;
  label: string;
  means: string | undefined;
  kind: Kind;
  good: 'up' | 'down' | null;
  read: (numbers: AnalyticsNumbers) => number | null;
  note?: string;
}

const TONES = { up: 'text-success-ink', down: 'text-error-ink', plain: 'text-ink-muted' };

export function MetricTiles({ data, currency }: { data: Analytics | undefined; currency: string }) {
  const format = useNumberFormat(currency);
  const { locale } = useSiteFormat();
  const means = data?.definitions ?? {};
  const money = (numbers: AnalyticsNumbers) => numbers.money?.find((m) => m.currency === currency);
  const now = data?.period;
  const hours = (minutes: number) => format(Math.round(minutes / 6) / 10, 'count');

  const tiles: Tile[] = [
    ...(now && now.money === null ? [] : [
      { id: 'revenue', label: __('Revenue', 'minpin'), means: means.revenue, kind: 'money', good: 'up', read: (n) => money(n)?.revenue ?? 0,
        note: now && money(now)?.refunded ? sprintf(/* translators: %s: amount of money. */ __('%s refunded', 'minpin'), format(money(now)!.refunded, 'money')) : undefined },
      { id: 'average', label: __('Average booking', 'minpin'), means: means.average, kind: 'money', good: 'up', read: (n) => money(n)?.average ?? null },
    ] satisfies Tile[]),
    { id: 'visits', label: __('Visits', 'minpin'), means: means.visits, kind: 'count', good: 'up', read: (n) => n.visits },
    { id: 'utilization', label: __('Utilization', 'minpin'), means: means.utilization, kind: 'percent', good: 'up', read: (n) => n.utilization,
      note: now && now.utilization !== null ? sprintf(/* translators: 1: booked hours, 2: working hours. */ __('%1$s of %2$s h', 'minpin'), hours(now.booked_minutes), hours(now.working_minutes)) : undefined },
    { id: 'new', label: __('New customers', 'minpin'), means: means.customers, kind: 'count', good: 'up', read: (n) => n.new_customers },
    { id: 'returning', label: __('Returning customers', 'minpin'), means: means.customers, kind: 'count', good: 'up', read: (n) => n.returning_customers },
    { id: 'cancelled', label: __('Cancellations', 'minpin'), means: means.cancelled, kind: 'percent', good: 'down', read: (n) => n.cancelled_rate,
      note: now && now.cancelled_rate !== null ? sprintf(/* translators: 1: a number of visits, 2: all visits. */ __('%1$s of %2$s visits', 'minpin'), format(now.statuses.cancelled ?? 0, 'count'), format(now.visits, 'count')) : undefined },
    { id: 'no-show', label: __('No-shows', 'minpin'), means: means.no_show, kind: 'percent', good: 'down', read: (n) => n.no_show_rate,
      note: now && now.no_show_rate !== null ? sprintf(__('%1$s of %2$s visits', 'minpin'), format(now.statuses['no-show'] ?? 0, 'count'), format(now.visits, 'count')) : undefined },
  ];

  return (
    <section className="an-tiles" aria-label={__('Key numbers', 'minpin')} aria-busy={!data} data-count={tiles.length}>
      {tiles.map((tile) => {
        const value = now ? tile.read(now) : null;
        const before = data?.previous ? tile.read(data.previous) : undefined;
        const change = changeOf(value, before, tile.kind, tile.good, locale);
        return (
          <div key={tile.id} className="an-tile">
            <div className="an-tile__label">
              <span>{tile.label}</span>
              {tile.means && <InfoTip name={tile.label}>{tile.means}</InfoTip>}
            </div>
            {now ? <div className="an-tile__num" style={{ '--len': format(value, tile.kind).length } as React.CSSProperties}>{format(value, tile.kind)}</div> : <span className="sk-block an-tile__sk" aria-hidden="true" />}
            {change && (
              <div className="an-tile__note">
                {change.text && <b className={TONES[change.tone]}>{change.text}</b>}
                {change.tone !== 'plain' && <span>{sprintf(/* translators: %s: the same number in the period before. */ __('was %s', 'minpin'), format(before, tile.kind))}</span>}
              </div>
            )}
            {tile.note && <div className="an-tile__note">{tile.note}</div>}
          </div>
        );
      })}
    </section>
  );
}
