// DayView.tsx — one day. On a wide screen a column per person who works or has a visit; on a phone a
// choice of the person: everybody as a list in time order, or one person on the time axis.
import React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { Avatar } from '@web/components/ui/Avatar';
import { Badge } from '@web/components/ui/Badge';
import { ChipGroup } from '@web/components/ui/Chip';
import { bookingStatusLabel, bookingStatusTone } from '@web/components/ui/bookingStatusTone';
import { clockText, formatDay } from './calendarDates';
import { blocksOf, blockStatus, visitsIn, type Block } from './calendarLayout';
import { TimeGrid } from './TimeGrid';
import type { CalendarPersonDay } from './useCalendar';
import type { CalendarViewProps } from './viewProps';
import { blockLabel, blockTime, blockWho, statusLook } from './visitWords';

interface Props extends CalendarViewProps {
  day: string;
  phone: boolean;
  /** The person chosen on a phone; null = everybody. */
  who: number | null;
  onWho: (employeeId: number | null) => void;
}

export function DayView({ day, phone, who, onWho, ...view }: Props) {
  const { data, names, timeFormat, locale, minute, today, onOpen } = view;
  const blocks = blocksOf(data.visits, day);
  const people = data.employees.map((person) => ({
    ...person,
    hours: person.days?.find((d) => d.date === day) ?? null,
    blocks: blocks.filter((b) => b.visits[0].employee_id === person.id),
  }));
  const here = people.filter((p) => p.blocks.length > 0 || (p.hours !== null && p.hours.work.length > 0));
  const away = people.filter((p) => !here.includes(p));
  const title = formatDay(day, locale, { weekday: 'long', day: 'numeric', month: 'long' });
  const awayLine = away.length > 0 && (
    <p className="cal-note">{sprintf(/* translators: %s: names of employees. */ __('Not working: %s', 'minpin'), away.map((p) => p.name).join(', '))}</p>
  );

  if (!phone) {
    return (
      <>
        {here.length === 0
          ? <p className="cal-empty">{__('Nobody works on this day and nothing is booked.', 'minpin')}</p>
          : (
            <TimeGrid
              {...view}
              label={title}
              columns={here.map((p) => ({
                key: String(p.id),
                day,
                employeeId: p.id,
                label: p.name,
                hours: p.hours,
                blocks: p.blocks,
                head: (
                  <>
                    <Avatar name={p.name} size="sm" />
                    <span className="cal-who"><b>{p.name}</b><small>{hoursText(p.hours, timeFormat)}</small></span>
                  </>
                ),
              }))}
            />
          )}
        {awayLine}
      </>
    );
  }

  const chosen = people.length === 1 ? people[0] : people.find((p) => p.id === who);
  return (
    <>
      {people.length > 1 && (
        <div className="cal-people">
          <ChipGroup
            ariaLabel={__('Employee', 'minpin')}
            items={[
              { id: 'all', label: __('Everyone', 'minpin'), count: visitsIn(blocks) },
              ...[...here, ...away].map((p) => ({ id: String(p.id), label: p.name, count: visitsIn(p.blocks) })),
            ]}
            activeId={chosen ? String(chosen.id) : 'all'}
            onSelect={(id) => onWho(id === 'all' ? null : Number(id))}
          />
        </div>
      )}
      {chosen ? (
        <>
          <p className="cal-note">{hoursText(chosen.hours, timeFormat)}</p>
          <TimeGrid
            {...view}
            label={`${chosen.name}, ${title}`}
            columns={[{ key: String(chosen.id), day, employeeId: chosen.id, label: chosen.name, hours: chosen.hours, blocks: chosen.blocks }]}
          />
        </>
      ) : (
        <>
          {blocks.length === 0
            ? <p className="cal-empty">{__('Nothing is booked on this day.', 'minpin')}</p>
            : (
              <ul className="cal-stream">
                {blocks.map((block, i) => (
                  <React.Fragment key={block.key}>
                    {day === today && block.start > minute && (i === 0 || blocks[i - 1].start <= minute) && <NowRow time={clockText(minute, timeFormat)} />}
                    <li><StreamRow block={block} names={names} timeFormat={timeFormat} onOpen={onOpen} /></li>
                  </React.Fragment>
                ))}
              </ul>
            )}
          {awayLine}
        </>
      )}
    </>
  );
}

function NowRow({ time }: { time: string }) {
  return <li className="cal-stream__now">{sprintf(/* translators: %s: the time now. */ __('Now, %s', 'minpin'), time)}</li>;
}

function StreamRow({ block, names, timeFormat, onOpen }: Pick<CalendarViewProps, 'names' | 'timeFormat' | 'onOpen'> & { block: Block }) {
  const [visit] = block.visits;
  const status = blockStatus(block);
  return (
    <button
      type="button"
      className="cal-stream__row"
      {...statusLook(block)}
      aria-label={blockLabel(block, names, timeFormat)}
      onClick={(e) => onOpen(block, e.currentTarget as HTMLElement)}
    >
      <span className="cal-stream__time">{blockTime(block, timeFormat)}</span>
      <Badge tone={bookingStatusTone(status)} withDot>{bookingStatusLabel(status)}</Badge>
      <b>{blockWho(block)}</b>
      <span className="cal-stream__what">
        {[names.service(visit.service_id), names.employee(visit.employee_id), names.location(visit.location_id)].filter(Boolean).join(', ')}
      </span>
    </button>
  );
}

export function hoursText(hours: CalendarPersonDay | null, timeFormat: string): string {
  if (hours === null) return '';
  if (hours.day_off) return __('Day off', 'minpin');
  if (hours.work.length === 0) return __('Not working', 'minpin');
  return hours.work.map((w) => `${clockText(w.start, timeFormat)}–${clockText(w.end, timeFormat)}`).join(', ');
}
