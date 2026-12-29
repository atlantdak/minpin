// src/Frontend/AdminApp/web/features/overview/OverviewPage.tsx
//
// Live Overview dashboard. Data comes from GET minpin/v1/reports/overview
// via useOverview(); the widget tree (./widgets/*) renders it. Before the first
// booking an administrator sees the setup steps instead (Welcome).
import React from 'react';
import { __ } from '@wordpress/i18n';
import { useRestClient } from '@web/providers/RestClientProvider';
import { useOverview } from '@core/queries/useOverview';
import type { OverviewData } from '@core/schemas/overview.schema';
import { COL_SPAN_CLASS, WIDE, layoutFor, type WidgetSlot } from './registry';
import { buildKpiTiles } from './kpiTiles';
import { Welcome, isSetUp } from './Welcome';
import { useMediaQuery } from '@web/hooks/useMediaQuery';
import { useCanOpenModule } from '@web/capabilities/useCanOpenModule';
import { WaitingWidget } from './widgets/WaitingWidget';
import { KpiStripWidget } from './widgets/KpiStripWidget';
import { RevenueChartWidget } from './widgets/RevenueChartWidget';
import { CapacityDonutWidget } from './widgets/CapacityDonutWidget';
import { RecentBookingsWidget } from './widgets/RecentBookingsWidget';
import { TodayScheduleWidget } from './widgets/TodayScheduleWidget';
import { ActivitiesWidget } from './widgets/ActivitiesWidget';
import { QuickAccessWidget } from './widgets/QuickAccessWidget';
import { Page } from '@web/components/layout/Page';
import { LoadError } from '@web/components/feedback/LoadError';
import { Sk, Skeleton } from '@web/components/feedback/Skeleton';
import { safeTimeZone, useSiteFormat, type SiteFormat } from './siteFormat';

function dateLabel(f: SiteFormat): string {
  return new Date().toLocaleDateString(f.locale, { weekday: 'long', month: 'long', day: 'numeric', timeZone: safeTimeZone(f.timeZone) });
}

function CardSkeleton({ rows }: { rows: number }) {
  return (
    <div className="ov-sk-card">
      <Sk w={150} h={20} />
      {Array.from({ length: rows }, (_, i) => <Sk key={i} h={40} />)}
    </div>
  );
}

function OverviewSkeleton() {
  return (
    <Skeleton label={__('Loading the overview…', 'minpin')} className="ov-grid">
      <div className="ov-span-12 ov-kpi-groups">
        {[4, 3].map((count) => (
          <div key={count} className="ov-kpis" data-count={count} style={{ '--n': count } as React.CSSProperties}>
            {Array.from({ length: count }, (_, i) => (
              <div key={i} className="ov-kpi">
                <Sk w="60%" className="ov-kpi__label" />
                <Sk w={72} h={34} className="ov-kpi__num" />
                <Sk w="75%" h={12} className="ov-kpi__note" />
              </div>
            ))}
          </div>
        ))}
      </div>
      <div className="ov-span-12"><CardSkeleton rows={4} /></div>
      <div className="ov-span-8"><CardSkeleton rows={4} /></div>
      <div className="ov-span-4"><CardSkeleton rows={4} /></div>
    </Skeleton>
  );
}

function OverviewGrid({ data }: { data: OverviewData }) {
  const site = useSiteFormat();
  const wide = useMediaQuery(WIDE);
  const canOpen = useCanOpenModule();
  const { board } = data;

  if (board?.setup && !isSetUp(board.setup)) {
    return (
      <div className="ov-grid">
        <div className="ov-span-12"><Welcome setup={board.setup} /></div>
        <div className="ov-span-12"><QuickAccessWidget totals={board.totals} /></div>
      </div>
    );
  }

  // The server sends null for what the viewer may not read: no widget, not an empty one.
  const shown: Record<string, boolean> = {
    'today-schedule': board !== undefined,
    waiting: board !== undefined && canOpen('bookings'),
    'revenue-chart': data.revenue7d !== null,
    'capacity-donut': data.capacity !== null,
    activities: data.activities !== null,
  };
  // A card whose neighbour is missing takes the whole row instead of leaving a hole.
  const partner: Record<string, string> = {
    'revenue-chart': 'waiting', waiting: 'revenue-chart', 'recent-bookings': 'activities',
  };
  const slots: WidgetSlot[] = layoutFor(wide)
    .filter((s) => !s.hidden && shown[s.widgetId] !== false)
    .map((s) => (shown[partner[s.widgetId]] === false ? { ...s, colSpan: 12 as const } : s));

  function renderWidget(id: string): React.ReactNode {
    switch (id) {
      case 'kpi-strip':       return <KpiStripWidget items={buildKpiTiles(data)} />;
      case 'waiting':         return board ? <WaitingWidget rows={board.waiting} /> : null;
      case 'revenue-chart':   return data.revenue7d ? <RevenueChartWidget points={data.revenue7d} previous={board?.revenue_previous7d ?? null} /> : null;
      case 'capacity-donut':  return data.capacity ? <CapacityDonutWidget data={data.capacity} /> : null;
      case 'recent-bookings': return <RecentBookingsWidget rows={data.recentBookings} />;
      case 'today-schedule':  return board ? <TodayScheduleWidget board={board} dateLabel={dateLabel(site)} /> : null;
      case 'activities':      return data.activities ? <ActivitiesWidget items={data.activities} /> : null;
      case 'quick-access':    return <QuickAccessWidget totals={board?.totals} />;
      default:                return null;
    }
  }

  return (
    <div className="ov-grid">
      {slots.map((slot) => (
        <div key={slot.widgetId} className={COL_SPAN_CLASS[slot.colSpan]}>
          {renderWidget(slot.widgetId)}
        </div>
      ))}
    </div>
  );
}

export function OverviewPage() {
  const client = useRestClient();
  const site = useSiteFormat();
  const { data, isLoading, isError, error, isFetching, refetch } = useOverview(client);

  return (
    <Page title={__('Overview', 'minpin')} subtitle={dateLabel(site)} breadcrumbs={[{ label: __('Overview', 'minpin') }]}>
      {isLoading && <OverviewSkeleton />}
      {isError && !data && (
        <LoadError error={error} onRetry={() => void refetch()} isRetrying={isFetching} />
      )}
      {data && <OverviewGrid data={data} />}
    </Page>
  );
}
