// MonthView.tsx — the weeks of a month. Every day says how many visits it has, and a bar compares it
// with the busiest day; a wide screen adds the first visits.
import React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { IconPlus } from '@web/components/ui/Icons';
import { datesLabel } from '@web/features/schedules/exceptions';
import { formatDay } from './calendarDates';
import { blocksOf, visitsIn } from './calendarLayout';
import { MoreVisits } from './MoreVisits';
import { closedForAll, datesOn, datesText } from './specialDates';
import { VisitChip } from './VisitChip';
import type { CalendarViewProps } from './viewProps';
import { visitCount } from './visitWords';

const IN_CELL = 3;

interface Props extends CalendarViewProps {
  /** Whole weeks. */
  days: string[];
  /** "Y-m" of the month on screen; the days around it are muted. */
  month: string;
  narrow: boolean;
}

export function MonthView({ days, month, narrow, ...view }: Props) {
  const { data, locale, today, onOpenDay, onNew } = view;
  const cells = days.map((day) => {
    const blocks = blocksOf(data.visits, day);
    return { day, blocks, count: visitsIn(blocks) };
  });
  const busiest = Math.max(1, ...cells.map((c) => c.count));
  const weeks = Array.from({ length: days.length / 7 }, (_, i) => cells.slice(i * 7, i * 7 + 7));

  const table = (
    <div className="cal-month">
      <table>
        <thead>
          <tr>{days.slice(0, 7).map((day) => <th key={day} scope="col">{formatDay(day, locale, { weekday: 'short' })}</th>)}</tr>
        </thead>
        <tbody>
          {weeks.map((week) => (
            <tr key={week[0].day}>
              {week.map(({ day, blocks, count }) => {
                const title = formatDay(day, locale, { weekday: 'long', day: 'numeric', month: 'long' });
                const special = datesOn(data.dates, day);
                const off = closedForAll(special) || data.nobody_works.includes(day);
                const said = datesText(special);
                const notes = off && said.length === 0 ? [__('Not working', 'minpin')] : said;
                return (
                  <td key={day} data-other={!day.startsWith(month) || undefined} data-off={off || undefined}>
                    <div className="cal-cell">
                      <button
                        type="button"
                        className="cal-date"
                        data-today={day === today || undefined}
                        aria-current={day === today ? 'date' : undefined}
                        aria-label={[title, visitCount(count), ...notes].join(', ')}
                        onClick={() => onOpenDay(day)}
                      >
                        <b>{Number(day.slice(8))}</b>
                        {count > 0 && <small>{count}</small>}
                        <span className="cal-date__load"><i style={{ width: `${(count / busiest) * 100}%` }} /></span>
                      </button>
                      {!narrow && notes.map((note) => <small key={note} className="cal-cell__note" aria-hidden="true">{note}</small>)}
                      {!narrow && blocks.slice(0, IN_CELL).map((block) => <VisitChip key={block.key} block={block} {...view} />)}
                      {!narrow && <MoreVisits count={blocks.length - IN_CELL} onOpen={() => onOpenDay(day)} />}
                      {!narrow && onNew && (
                        <button
                          type="button"
                          className="cal-add"
                          aria-label={sprintf(/* translators: %s: day. */ __('New booking on %s', 'minpin'), title)}
                          onClick={() => onNew({ day, minute: null, employeeId: null })}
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
  if (!narrow || data.dates.length === 0) return table;

  // The cells of a phone have no room for words.
  return (
    <>
      {table}
      <ul className="cal-dates" aria-label={__('Days off and special hours', 'minpin')}>
        {data.dates.map((d) => (
          <li key={`${d.employee_id}|${d.name}|${d.type}|${d.start_date}`}>
            <b>{datesLabel(d.start_date, d.end_date, locale)}</b> <span>{datesText([d])[0]}</span>
          </li>
        ))}
      </ul>
    </>
  );
}
