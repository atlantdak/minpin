import React from 'react';
import { __ } from '@wordpress/i18n';
import { BookingStatusEnum, type BookingStatus } from '@core/schemas/booking.schema';
import type { Analytics } from '@core/schemas/analytics.schema';
import { bookingStatusLabel, bookingStatusTone } from '@web/components/ui/bookingStatusTone';
import { WidgetCard } from '@web/features/overview/widgets/WidgetCard';
import { useNumberFormat } from './analyticsMetrics';

/** How the visits of the period split by status. */
export function StatusCard({ data, currency }: { data: Analytics; currency: string }) {
  const format = useNumberFormat(currency);
  const { statuses, visits } = data.period;
  const before = data.previous?.statuses;
  const rows = BookingStatusEnum.options.filter((s) => (statuses[s] ?? 0) > 0);
  if (rows.length === 0) return null;

  return (
    <WidgetCard title={__('Visits by status', 'minpin')}>
      <table className="an-table an-status">
        <thead>
          <tr>
            <th scope="col">{__('Status', 'minpin')}</th>
            <th scope="col">{__('Visits', 'minpin')}</th>
            <th scope="col">{__('Share', 'minpin')}</th>
            {before && <th scope="col">{__('Period before', 'minpin')}</th>}
          </tr>
        </thead>
        <tbody>
          {rows.map((status: BookingStatus) => (
            <tr key={status}>
              <th scope="row">
                {bookingStatusLabel(status)}
                <span className="an-bar" aria-hidden="true">
                  <span className={`an-bar__fill an-bar__fill--${bookingStatusTone(status)}`} style={{ width: `${(statuses[status]! / visits) * 100}%` }} />
                </span>
              </th>
              <td>{format(statuses[status], 'count')}</td>
              <td>{format((statuses[status]! / visits) * 100, 'percent')}</td>
              {before && <td className="an-table__quiet">{format(before[status] ?? 0, 'count')}</td>}
            </tr>
          ))}
        </tbody>
      </table>
    </WidgetCard>
  );
}
