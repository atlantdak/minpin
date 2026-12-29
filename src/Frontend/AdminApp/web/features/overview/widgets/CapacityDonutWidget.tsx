// src/Frontend/AdminApp/web/features/overview/widgets/CapacityDonutWidget.tsx
import React from 'react';
import { __, _x } from '@wordpress/i18n';
import { Chart as ChartJS, ArcElement, Tooltip, Legend } from 'chart.js';
import { Doughnut } from 'react-chartjs-2';
import { WidgetCard } from './WidgetCard';
import { useThemeTokens } from '@web/hooks/useThemeTokens';
import type { CapacityData } from '../mockData';

ChartJS.register(ArcElement, Tooltip, Legend);

// Те же два цвета, что у точек легенды ниже: bg-brand-mark и bg-line-strong.
const DONUT_TOKENS = ['--brand-mark', '--line-strong'] as const;

export function CapacityDonutWidget({ data }: { data: CapacityData }) {
  const t = useThemeTokens(DONUT_TOKENS);
  const chartData = {
    labels: [__('Booked', 'minpin'), _x('Open', 'free working time', 'minpin')],
    datasets: [
      {
        data: [data.booked, data.open],
        backgroundColor: [t['--brand-mark'], t['--line-strong']],
        borderWidth: 0,
        hoverOffset: 4,
      },
    ],
  };
  const options = {
    responsive: true,
    maintainAspectRatio: false,
    cutout: '70%',
    plugins: { legend: { display: false } },
  };
  return (
    <WidgetCard title={__('Capacity today', 'minpin')} subtitle={__('Booked vs open', 'minpin')} bodyClassName="p-5">
      <div className="relative h-48">
        <Doughnut data={chartData} options={options} />
        <div className="pointer-events-none absolute inset-0 flex flex-col items-center justify-center">
          <div className="text-meta text-ink-muted">{__('Utilization', 'minpin')}</div>
          <div className="text-num-hero font-medium tracking-num tabular-nums text-ink leading-none">
            {data.percentBooked}%
          </div>
        </div>
      </div>
      <div className="mt-4 grid grid-cols-2 gap-3 text-body">
        <div className="flex items-center justify-between rounded-lg bg-surface-muted px-3 py-2">
          <span className="inline-flex items-center gap-2 text-ink-subtle">
            <span className="h-2 w-2 rounded-full bg-brand-mark" />
            {__('Booked', 'minpin')}
          </span>
          <span className="font-semibold tabular-nums text-ink">{data.booked}</span>
        </div>
        <div className="flex items-center justify-between rounded-lg bg-surface-muted px-3 py-2">
          <span className="inline-flex items-center gap-2 text-ink-subtle">
            <span className="h-2 w-2 rounded-full bg-line-strong" />
            {_x('Open', 'free working time', 'minpin')}
          </span>
          <span className="font-semibold tabular-nums text-ink">{data.open}</span>
        </div>
      </div>
    </WidgetCard>
  );
}
