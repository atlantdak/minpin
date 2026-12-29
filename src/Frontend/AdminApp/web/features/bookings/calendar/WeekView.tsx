// WeekView.tsx — seven days. A wide screen shows people against days, or one person's week on the
// time axis; a narrow one the seven days one under another.
import React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { Avatar } from '@web/components/ui/Avatar';
import { IconPlus } from '@web/components/ui/Icons';
import { formatDay } from './calendarDates';
import { blocksOf, visitsIn } from './calendarLayout';
import { hoursText } from './DayView';
import { MoreVisits } from './MoreVisits';
import { datesOn, datesText, isClosure } from './specialDates';
import { TimeGrid } from './TimeGrid';
import { VisitChip } from './VisitChip';
import type { CalendarViewProps } from './viewProps';
import { visitCount } from './visitWords';

const IN_CELL = 3;
const IN_LIST = 3;

interface Props extends CalendarViewProps {
  days: string[];
  narrow: boolean;
}

export function WeekView({ days, narrow, ...view }: Props) {
  const { data, locale, today, timeFormat, onOpenDay, onNew } = view;
  const week = days.map((day) => ({
    day,
    blocks: blocksOf(data.visits, day),
    // The rows of the people already show their own hours; a phone has no rows.
    notes: datesText(datesOn(data.dates, day).filter((d) => narrow || isClosure(d))),
    title: formatDay(day, locale, { weekday: 'long', day: 'numeric', month: 'long' }),
  }));

  const head = ({ day, blocks, title, notes }: typeof week[number], long = false) => (
    <button type="button" className="cal-dayhead" data-today={day === today || undefined} aria-label={[title, visitCount(visitsIn(blocks)), ...notes].join(', ')} onClick={() => onOpenDay(day)}>
      <b>{long ? title : formatDay(day, locale, { weekday: 'short', day: 'numeric' })}</b>
      <small>{visitCount(visitsIn(blocks))}</small>
      {notes.map((note) => <small key={note} className="cal-dayhead__note">{note}</small>)}
    </button>
  );

  if (narrow) {
    return (
      <div className="cal-days">
        {week.map((d) => (
          <section key={d.day} className="cal-days__day" aria-label={d.title}>
            {head(d, true)}
            {d.blocks.slice(0, IN_LIST).map((block) => <VisitChip key={block.key} block={block} {...view} />)}
            <MoreVisits count={d.blocks.length - IN_LIST} onOpen={() => onOpenDay(d.day)} />
          </section>
        ))}
      </div>
    );
  }

  if (data.employees.length === 1) {
    const [person] = data.employees;
    return (
      <TimeGrid
        {...view}
        label={person.name}
        columns={week.map((d) => ({
          key: d.day,
          day: d.day,
          employeeId: person.id,
          label: `${person.name}, ${d.title}`,
          hours: person.days?.find((h) => h.date === d.day) ?? null,
          blocks: d.blocks,
          head: head(d),
        }))}
      />
    );
  }

  return (
    <div className="cal-week">
      <table>
        <thead>
          <tr>
            <th scope="col"><span className="visually-hidden">{__('Employee', 'minpin')}</span></th>
            {week.map((d) => <th key={d.day} scope="col">{head(d)}</th>)}
          </tr>
        </thead>
        <tbody>
          {data.employees.map((person) => (
            <tr key={person.id}>
              <th scope="row">
                <span className="cal-week__who"><Avatar name={person.name} size="sm" /><b>{person.name}</b></span>
              </th>
              {week.map((d) => {
                const blocks = d.blocks.filter((b) => b.visits[0].employee_id === person.id);
                const hours = person.days?.find((h) => h.date === d.day) ?? null;
                const off = hours !== null && hours.work.length === 0;
                return (
                  <td key={d.day} data-off={off || undefined}>
                    <div className="cal-cell">
                      {hours && <small className="cal-cell__hours">{hoursText(hours, timeFormat)}</small>}
                      {blocks.slice(0, IN_CELL).map((block) => <VisitChip key={block.key} block={block} {...view} />)}
                      <MoreVisits count={blocks.length - IN_CELL} onOpen={() => onOpenDay(d.day, person.id)} />
                      {onNew && (
                        <button
                          type="button"
                          className="cal-add"
                          aria-label={sprintf(/* translators: 1: employee, 2: day. */ __('New booking with %1$s, %2$s', 'minpin'), person.name, d.title)}
                          onClick={() => onNew({ day: d.day, minute: null, employeeId: person.id })}
                        >
                          <IconPlus size={14} />
                        </button>
                      )}
                    </div>
                  </td>
                );
              })}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}
