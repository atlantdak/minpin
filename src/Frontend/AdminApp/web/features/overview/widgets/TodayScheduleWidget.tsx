// src/Frontend/AdminApp/web/features/overview/widgets/TodayScheduleWidget.tsx
//
// Today by employee. Wide: a timeline, one row per person, hours across. Narrow: the same day as a
// small bar per person that opens into the list of their visits.
import React, { useEffect, useId, useState } from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import { WidgetCard } from './WidgetCard';
import { MoreLink } from './MoreLink';
import type { BoardVisit, OverviewBoard } from '@core/schemas/overview.schema';
import { bookingStatusLabel } from '@web/components/ui/bookingStatusTone';
import { Avatar } from '@web/components/ui/Avatar';
import { IconChevronDown, IconPlus } from '@web/components/ui/Icons';
import { Link } from '@web/router/Link';
import { useCanOpenModule } from '@web/capabilities/useCanOpenModule';
import { useCan } from '@web/capabilities/useCan';
import { useMediaQuery } from '@web/hooks/useMediaQuery';
import { axisHours, boardRows, clock, dayRange, offHours, place, toLanes, type BoardRow, type Span } from '../dayBoard';
import { WIDE } from '../registry';

// In em of the block's text (12.5px): lanes grow with an enlarged font.
const LANE_HEIGHT = 4.16;
const LANE_GAP = 0.32;
const ROW_PADDING = 0.48;
const em = (value: number) => `${value.toFixed(2)}em`;

/** The site's clock, moving while the page stays open. Null when the day of the board is over. */
function useBoardMinute(board: OverviewBoard): number | null {
  const [now, setNow] = useState(board.now);
  useEffect(() => {
    const loaded = Date.now();
    setNow(board.now);
    const timer = setInterval(() => setNow(board.now + Math.floor((Date.now() - loaded) / 60_000)), 60_000);
    return () => clearInterval(timer);
  }, [board]);
  return now < 1440 ? now : null;
}

const bookingRoute = (id: number) => ({ module: 'bookings', view: 'detail', entityId: id });

function visitName(v: BoardVisit): string {
  return sprintf(
    // Starts with the words on the block, so a spoken command by them works.
    /* translators: 1: customer, 2: service, 3: start time, 4: end time, 5: status, 6: booking number. */
    __('%1$s, %2$s, %3$s to %4$s, %5$s, booking %6$d', 'minpin'),
    v.customer, v.service, clock(v.start), clock(v.end), bookingStatusLabel(v.status), v.booking_id,
  );
}

function look(status: BoardVisit['status']): string {
  if (status === 'pending' || status === 'on-hold') return 'ov-visit--waiting';
  if (status === 'completed') return 'ov-visit--done';
  if (status === 'no-show') return 'ov-visit--missed';
  return '';
}

function rest(row: BoardRow): string | null {
  if (row.employee.day_off) return __('Day off', 'minpin');
  if (row.employee.hours !== null && row.employee.hours.length === 0) return __('Not working today', 'minpin');
  return null;
}

const at = (span: Span, range: Span): React.CSSProperties => {
  const { left, width } = place(span, range);
  return { left: `${left}%`, width: `${width}%` };
};

function Person({ row, note }: { row: BoardRow; note?: string }) {
  return (
    <span className="ov-person">
      <Avatar name={row.employee.name} size="sm" />
      <span className="ov-person__text">
        <span className="ov-person__name">{row.employee.name}</span>
        {(note ?? row.places.join(', ')) !== '' && <span className="ov-person__note">{note ?? row.places.join(', ')}</span>}
      </span>
    </span>
  );
}

function Timeline({ rows, range, now, canOpen }: { rows: BoardRow[]; range: Span; now: number | null; canOpen: boolean }) {
  const hours = axisHours(range);
  const nowLeft = now !== null && now >= range.start && now <= range.end ? place({ start: now, end: now }, range).left : null;
  return (
    <div className="ov-line">
      <div className="ov-line__axis" aria-hidden="true">
        {hours.map((h) => <span key={h} style={{ left: `${place({ start: h, end: h }, range).left}%` }}>{clock(h)}</span>)}
      </div>
      <ul className="ov-line__rows">
        {rows.map((row) => {
          const lanes = toLanes(row.visits);
          const count = Math.max(1, ...lanes.map((l) => l.lane + 1));
          const off = rest(row);
          return (
            <li key={row.employee.id} className="ov-line__row">
              <Person row={row} />
              <div className="ov-line__track" style={{ minHeight: em(count * LANE_HEIGHT + ROW_PADDING * 2) }}>
                {hours.map((h) => <i key={h} className="ov-line__tick" style={{ left: `${place({ start: h, end: h }, range).left}%` }} aria-hidden="true" />)}
                {row.employee.hours !== null && offHours(row.employee.hours, range).map((o) => (
                  <i key={o.start} className="ov-line__off" style={at(o, range)} aria-hidden="true" />
                ))}
                {off && <span className="ov-line__rest">{off}</span>}
                {nowLeft !== null && <i className="ov-line__now" style={{ left: `${nowLeft}%` }} aria-hidden="true" />}
                {lanes.map(({ visit, lane }) => {
                  const style = { ...at(visit, range), top: em(ROW_PADDING + lane * LANE_HEIGHT), height: em(LANE_HEIGHT - LANE_GAP) };
                  const inside = (
                    <>
                      <b>{visit.customer}</b>{' '}
                      <span>{visit.service}</span>
                    </>
                  );
                  const props = { className: `ov-visit ${look(visit.status)}`, style, title: `${clock(visit.start)}–${clock(visit.end)} ${visit.customer}, ${visit.service}` };
                  return canOpen
                    ? <Link key={visit.id} to={bookingRoute(visit.booking_id)} aria-label={visitName(visit)} {...props}>{inside}</Link>
                    : <span key={visit.id} {...props}>{inside}</span>;
                })}
              </div>
            </li>
          );
        })}
      </ul>
    </div>
  );
}

function CompactRow({ row, range, now, canOpen, startOpen }: { row: BoardRow; range: Span; now: number | null; canOpen: boolean; startOpen: boolean }) {
  const [open, setOpen] = useState(startOpen);
  const listId = useId();
  const next = row.visits.filter((v) => v.status !== 'completed' && v.status !== 'no-show').sort((a, b) => a.start - b.start).find((v) => now === null || v.end > now);
  const note = rest(row) ?? (next
    ? sprintf(/* translators: 1: customer, 2: time. */ __('Next: %1$s, %2$s', 'minpin'), next.customer, clock(next.start))
    : row.visits.length > 0 ? __('No more visits today', 'minpin') : __('No visits today', 'minpin'));
  const bar = (
    <span className="ov-bar" aria-hidden="true">
      {row.employee.hours !== null && offHours(row.employee.hours, range).map((o) => <i key={o.start} className="ov-bar__off" style={at(o, range)} />)}
      {row.visits.map((v) => <i key={v.id} className={`ov-bar__visit ${look(v.status)}`} style={at(v, range)} />)}
      {now !== null && now >= range.start && now <= range.end && <i className="ov-line__now" style={{ left: `${place({ start: now, end: now }, range).left}%` }} />}
    </span>
  );
  if (row.visits.length === 0) {
    return <li className="ov-day__row"><span className="ov-day__head"><Person row={row} note={note} /></span>{bar}</li>;
  }
  return (
    <li className="ov-day__row">
      <button type="button" className="ov-day__head" aria-expanded={open} aria-controls={listId} onClick={() => setOpen(!open)}>
        <Person row={row} note={note} />
        <span className="ov-day__count">
          {sprintf(/* translators: %d: number of visits. */ _n('%d visit', '%d visits', row.visits.length, 'minpin'), row.visits.length)}
        </span>
        <span className="ov-day__chev"><IconChevronDown size={18} /></span>
      </button>
      {bar}
      <ul id={listId} className="ov-day__list" hidden={!open}>
        {row.visits.map((v) => {
          const inside = (
            <>
              <span className="ov-day__time">{clock(v.start)}</span>
              <span className="ov-day__what">{v.customer}, {v.service}</span>
              <span className={`ov-day__status ${look(v.status)}`}>{bookingStatusLabel(v.status)}</span>
            </>
          );
          return (
            <li key={v.id}>
              {canOpen
                ? <Link to={bookingRoute(v.booking_id)} className="ov-day__visit">{inside}</Link>
                : <span className="ov-day__visit">{inside}</span>}
            </li>
          );
        })}
      </ul>
    </li>
  );
}

export function TodayScheduleWidget({ board, dateLabel }: { board: OverviewBoard; dateLabel: string }) {
  const canOpen = useCanOpenModule();
  const canBook = useCan('minpin_manage_bookings');
  const wide = useMediaQuery(WIDE);
  const now = useBoardMinute(board);
  const [locationId, setLocationId] = useState<number | null>(null);
  const selectId = useId();
  const bookings = canOpen('bookings');

  // A refreshed board may no longer have the chosen place.
  const chosen = board.locations.some((l) => l.id === locationId) ? locationId : null;
  const rows = boardRows(board, chosen);
  const range = dayRange(rows.map((r) => r.employee), rows.flatMap((r) => r.visits));

  return (
    <WidgetCard
      title={__("Today's schedule", 'minpin')}
      subtitle={dateLabel}
      className="ov-schedule"
      action={(
        <div className="ov-schedule__tools">
          {board.locations.length > 1 && (
            <>
              <label htmlFor={selectId} className="ov-schedule__label">{__('Location', 'minpin')}</label>
              <select
                id={selectId}
                className="bk-select"
                aria-label={__('Location', 'minpin')}
                value={chosen ?? ''}
                onChange={(e) => setLocationId(Number((e.target as HTMLSelectElement).value) || null)}
              >
                <option value="">{__('All locations', 'minpin')}</option>
                {board.locations.map((l) => <option key={l.id} value={l.id}>{l.name}</option>)}
              </select>
            </>
          )}
          {wide && bookings && canBook && (
            <Link to={{ module: 'bookings', view: 'new', entityId: null, params: {} }} className="btn btn--primary">
              <span className="btn__icon"><IconPlus size={16} /></span>
              {__('New booking', 'minpin')}
            </Link>
          )}
        </div>
      )}
    >
      {rows.length === 0 ? (
        <p className="ov-empty">{__('No visits today.', 'minpin')}</p>
      ) : wide ? (
        <Timeline rows={rows} range={range} now={now} canOpen={bookings} />
      ) : (
        <>
          <div className="ov-day__axis" aria-hidden="true">
            {axisHours(range, 4).map((h) => <span key={h} style={{ left: `${place({ start: h, end: h }, range).left}%` }}>{clock(h)}</span>)}
          </div>
          <ul className="ov-day">
            {rows.map((row) => (
              <CompactRow key={row.employee.id} row={row} range={range} now={now} canOpen={bookings} startOpen={row === rows.find((r) => r.visits.length > 0)} />
            ))}
          </ul>
        </>
      )}
      {bookings && (
        <div className="ov-schedule__foot">
          <MoreLink
            to={{ module: 'bookings', view: 'list', params: { when: 'today' } }}
            label={__('Open full day', 'minpin')}
            about={__('all bookings of today', 'minpin')}
          />
        </div>
      )}
    </WidgetCard>
  );
}
