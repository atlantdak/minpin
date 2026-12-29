// CalendarLegend.tsx — what the colours and the grey of the calendar mean. Only what is on the screen.
import React from 'react';
import { __ } from '@wordpress/i18n';
import { BookingStatusEnum } from '@core/schemas/booking.schema';
import { bookingStatusLabel } from '@web/components/ui/bookingStatusTone';
import type { CalendarVisit } from './useCalendar';
import { lookOf } from './visitWords';

interface Props {
  /** None when the view shows numbers instead of visits (a month on a phone). */
  visits: readonly CalendarVisit[];
  month: boolean;
  /** Whether the view draws hours: the lists of a phone do not. */
  hours: boolean;
}

export function CalendarLegend({ visits, month, hours }: Props) {
  const shown = BookingStatusEnum.options.filter((status) => visits.some((visit) => visit.status === status));
  return (
    <ul className="cal-legend" aria-label={__('What the colors mean', 'minpin')}>
      {shown.map((status) => (
        <li key={status}><i className="cal-chip" {...lookOf(status)} aria-hidden="true" />{bookingStatusLabel(status)}</li>
      ))}
      {hours && <li><i className="cal-legend__off" aria-hidden="true" />{__('Not working', 'minpin')}</li>}
      {month && <li><i className="cal-legend__load" aria-hidden="true" />{__('The longer the line, the busier the day', 'minpin')}</li>}
    </ul>
  );
}
