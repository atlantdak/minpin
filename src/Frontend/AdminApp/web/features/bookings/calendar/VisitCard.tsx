// VisitCard.tsx — a short card of a visit: who, what, when, with whom, the status, and the way into
// the booking. A group visit lists its bookings.
import React, { useEffect, useRef } from 'react';
import { __ } from '@wordpress/i18n';
import { Badge } from '@web/components/ui/Badge';
import { Button } from '@web/components/ui/Button';
import { Popover } from '@web/components/overlay/Popover';
import { bookingStatusLabel, bookingStatusTone } from '@web/components/ui/bookingStatusTone';
import { formatMinutes } from '../bookingRowFormat';
import { formatDay } from './calendarDates';
import type { Block } from './calendarLayout';
import { blockTime, blockWho, type Names } from './visitWords';

interface Props {
  block: Block;
  anchor: HTMLElement;
  names: Names;
  timeFormat: string;
  locale: string;
  onClose: () => void;
  onOpenBooking: (bookingId: number) => void;
}

export function VisitCard({ block, anchor, names, timeFormat, locale, onClose, onOpenBooking }: Props) {
  const anchorRef = useRef<HTMLElement | null>(anchor);
  anchorRef.current = anchor;
  const card = useRef<HTMLDivElement>(null);
  useEffect(() => { card.current?.querySelector<HTMLElement>('button')?.focus(); }, [block.key]);

  const [visit] = block.visits;
  const single = block.visits.length === 1;
  const facts = [
    { label: __('When', 'minpin'), value: `${formatDay(visit.start.slice(0, 10), locale, { weekday: 'short', day: 'numeric', month: 'short' })}, ${blockTime(block, timeFormat)} (${formatMinutes(visit.minutes)})` },
    { label: __('Service', 'minpin'), value: names.service(visit.service_id) },
    { label: __('Employee', 'minpin'), value: names.employee(visit.employee_id) },
    { label: __('Location', 'minpin'), value: names.location(visit.location_id) },
    { label: __('People', 'minpin'), value: single && visit.people > 1 ? String(visit.people) : '' },
  ].filter((fact) => fact.value !== '');

  return (
    <Popover open onClose={onClose} anchorRef={anchorRef} label={blockWho(block)} closeOnFocusOut>
      <div ref={card} className="cal-card" role="group" aria-label={blockWho(block)}>
        <div className="cal-card__head">
          <b>{blockWho(block)}</b>
          {single && <Badge tone={bookingStatusTone(visit.status)} withDot>{bookingStatusLabel(visit.status)}</Badge>}
        </div>
        <dl>
          {facts.map((fact) => <div key={fact.label}><dt>{fact.label}</dt><dd>{fact.value}</dd></div>)}
        </dl>
        {single ? (
          <div className="cal-card__foot">
            <Button variant="primary" size="control" onClick={() => onOpenBooking(visit.booking_id)}>{__('Open booking', 'minpin')}</Button>
          </div>
        ) : (
          <ul>
            {block.visits.map((v) => (
              <li key={v.id}>
                <button type="button" className="cal-card__booking" onClick={() => onOpenBooking(v.booking_id)}>
                  <b>{v.customer}{v.people > 1 && ` (${v.people})`}</b>
                  <Badge tone={bookingStatusTone(v.status)} withDot>{bookingStatusLabel(v.status)}</Badge>
                </button>
              </li>
            ))}
          </ul>
        )}
      </div>
    </Popover>
  );
}
