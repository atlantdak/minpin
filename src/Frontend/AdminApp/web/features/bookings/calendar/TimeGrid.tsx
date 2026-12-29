// TimeGrid.tsx — columns of one day each (a person's day, or a day of one person's week) on a common
// time axis: hours, breaks, visits, the line of now.
//
// An empty place is one button per column: the mouse or the arrow keys move its mark by a quarter of
// an hour, a click or Enter starts a booking there. With a mouse a visit can be dragged to another
// time or column; nothing moves until the page has asked and the server has agreed.
import React, { useEffect, useMemo, useRef, useState } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { bookingStatusLabel } from '@web/components/ui/bookingStatusTone';
import { DAY, clockText, skippedTime, type Span } from './calendarDates';
import { blockStatus, hoursToShow, isMovable, MIN_DRAWN, offHours, toLanes, type Block } from './calendarLayout';
import type { CalendarPersonDay, CalendarVisit } from './useCalendar';
import type { CalendarViewProps } from './viewProps';
import { blockLabel, blockTime, blockWho, statusLook } from './visitWords';

const SNAP = 15;
/** The mouse has to travel this far before a press becomes a drag. */
const DRAG_FROM = 6;
/** Closer than this to an edge of the box the drag scrolls it. */
const SCROLL_EDGE = 40;

export interface TimeColumn {
  key: string;
  day: string;
  employeeId: number;
  /** The head of the column; none for a single column named elsewhere. */
  head?: React.ReactNode;
  /** Names the column in the labels of its empty places. */
  label: string;
  /** null: the hours are not known to the viewer. */
  hours: CalendarPersonDay | null;
  blocks: Block[];
}

interface Props extends Pick<CalendarViewProps, 'names' | 'today' | 'minute' | 'timeZone' | 'timeFormat' | 'onOpen' | 'onNew' | 'onMove'> {
  columns: TimeColumn[];
  label: string;
}

interface Drag { block: Block; column: string; start: number }

const snap = (minute: number): number => Math.floor(minute / SNAP) * SNAP;

export function TimeGrid({ columns, label, names, today, minute, timeZone, timeFormat, onOpen, onNew, onMove }: Props) {
  const box = useRef<HTMLDivElement>(null);
  const columnEls = useRef(new Map<string, HTMLElement>());
  const stopDrag = useRef<(() => void) | null>(null);
  /** The click after a drag, finished or given up, is not a press on the visit. */
  const dragged = useRef(false);
  const [drag, setDrag] = useState<Drag | null>(null);

  const shown = hoursToShow(columns.flatMap((c) => (c.hours ? [c.hours] : [])), columns.flatMap((c) => c.blocks));
  const hours = Array.from({ length: (shown.end - shown.start) / 60 }, (_, i) => shown.start + i * 60);
  const days = columns.map((c) => c.day).join();
  const skipped = useMemo(
    () => new Map([...new Set(days.split(','))].map((day) => [day, skippedTime(day, timeZone)])),
    [days, timeZone],
  );

  // Opens on what matters: an hour before now, or the first working hour.
  useEffect(() => {
    if (!box.current) return;
    const first = columns.some((c) => c.day === today) ? minute - 60 : shown.start + 45;
    box.current.scrollTop = ((first - shown.start) / (shown.end - shown.start)) * box.current.scrollHeight;
    // eslint-disable-next-line react-hooks/exhaustive-deps -- only when other days are opened
  }, [days]);

  useEffect(() => () => stopDrag.current?.(), []);

  const minuteAt = (el: HTMLElement, clientY: number): number => {
    const rect = el.getBoundingClientRect();
    return shown.start + ((clientY - rect.top) / rect.height) * (shown.end - shown.start);
  };

  function beginDrag(block: Block, column: string, e: React.PointerEvent): void {
    dragged.current = false;
    if (!onMove || !isMovable(block) || e.button !== 0 || e.pointerType !== 'mouse') return;
    const { clientX: fromX, clientY: fromY } = e;
    const grabbed = fromY - (e.currentTarget as HTMLElement).getBoundingClientRect().top;
    let target: Drag | null = null;

    const move = (ev: PointerEvent) => {
      if (target === null && Math.hypot(ev.clientX - fromX, ev.clientY - fromY) < DRAG_FROM) return;
      ev.preventDefault();
      dragged.current = true;
      const over = [...columnEls.current].find(([, el]) => {
        const rect = el.getBoundingClientRect();
        return ev.clientX >= rect.left && ev.clientX < rect.right;
      })?.[0] ?? target?.column ?? column;
      const el = columnEls.current.get(over);
      if (!el) return;
      const start = snap(minuteAt(el, ev.clientY - grabbed) + SNAP / 2);
      target = { block, column: over, start: Math.max(shown.start, Math.min(start, shown.end - SNAP)) };
      setDrag(target);
      const edge = box.current?.getBoundingClientRect();
      if (box.current && edge) {
        if (ev.clientY > edge.bottom - SCROLL_EDGE) box.current.scrollTop += 12;
        else if (ev.clientY < edge.top + SCROLL_EDGE * 2) box.current.scrollTop -= 12;
        if (ev.clientX > edge.right - SCROLL_EDGE) box.current.scrollLeft += 12;
        else if (ev.clientX < edge.left + SCROLL_EDGE * 2) box.current.scrollLeft -= 12;
      }
    };
    const stop = () => {
      window.removeEventListener('pointermove', move);
      window.removeEventListener('pointerup', drop);
      window.removeEventListener('pointercancel', stop);
      window.removeEventListener('keydown', escape, true);
      stopDrag.current = null;
      setDrag(null);
    };
    const drop = (ev: PointerEvent) => {
      const done = target;
      stop();
      if (done === null) return;
      const edge = box.current?.getBoundingClientRect();
      const outside = edge && (ev.clientX < edge.left || ev.clientX > edge.right || ev.clientY < edge.top || ev.clientY > edge.bottom);
      const to = columns.find((c) => c.key === done.column);
      if (outside || !to || (done.column === column && done.start === block.start)) return;
      onMove(block.visits[0], { day: to.day, minute: done.start, employeeId: to.employeeId });
    };
    const escape = (ev: KeyboardEvent) => {
      if (ev.key !== 'Escape') return;
      ev.preventDefault();
      ev.stopPropagation();
      stop();
    };
    window.addEventListener('pointermove', move);
    window.addEventListener('pointerup', drop);
    window.addEventListener('pointercancel', stop);
    window.addEventListener('keydown', escape, true);
    stopDrag.current = stop;
  }

  const place = (span: Span): React.CSSProperties => ({
    top: `calc(var(--hour) * ${(Math.max(span.start, shown.start) - shown.start) / 60})`,
    height: `calc(var(--hour) * ${Math.max(0, Math.min(span.end, shown.end) - Math.max(span.start, shown.start)) / 60})`,
  });
  const heads = columns.some((c) => c.head !== undefined);

  return (
    <div
      ref={box}
      className={`cal-grid${drag ? ' is-dragging' : ''}`}
      role="group"
      aria-label={label}
      style={{ '--cols': columns.length, '--hours': hours.length } as React.CSSProperties}
    >
      {heads && (
        <div className="cal-grid__heads">
          <span className="cal-grid__corner" />
          {columns.map((c) => <div key={c.key} className="cal-grid__head" data-today={c.day === today || undefined}>{c.head}</div>)}
        </div>
      )}
      <div className="cal-grid__body">
        <div className="cal-grid__axis" aria-hidden="true">
          {hours.map((hour) => <span key={hour} style={place({ start: hour, end: hour + 60 })}>{clockText(hour, timeFormat)}</span>)}
        </div>
        {columns.map((column) => {
          const gap = skipped.get(column.day);
          return (
            <div
              key={column.key}
              className="cal-col"
              ref={(el) => { if (el) columnEls.current.set(column.key, el); else columnEls.current.delete(column.key); }}
            >
              {column.hours && offHours(column.hours.work, shown).map((off) => (
                <span key={`off-${off.start}`} className="cal-col__off" style={place(off)}>{__('Not working', 'minpin')}</span>
              ))}
              {column.hours?.breaks.map((rest) => (
                <span key={`rest-${rest.start}`} className="cal-col__rest" style={place(rest)}>
                  {rest.type === 'lunch' ? __('Lunch', 'minpin') : __('Break', 'minpin')}
                </span>
              ))}
              {gap && <span className="cal-col__rest" style={place(gap)}>{__('Skipped: the clocks go forward', 'minpin')}</span>}
              {onNew && (
                <FreeTime
                  column={column}
                  shown={shown}
                  first={column.hours?.work[0]?.start ?? shown.start + 60}
                  timeFormat={timeFormat}
                  minuteAt={minuteAt}
                  onPick={(at) => onNew({ day: column.day, minute: at, employeeId: column.employeeId })}
                />
              )}
              {toLanes(column.blocks).map(({ block, lane, lanes }) => (
                <button
                  key={block.key}
                  type="button"
                  className="cal-visit"
                  {...statusLook(block)}
                  data-short={block.end - block.start < 45 || undefined}
                  data-movable={(onMove && isMovable(block)) || undefined}
                  data-moving={drag?.block.key === block.key || undefined}
                  aria-label={blockLabel(block, names, timeFormat)}
                  style={{
                    ...place({ start: block.start, end: Math.min(DAY, Math.max(block.end, block.start + MIN_DRAWN)) }),
                    insetInlineStart: `calc(${(lane / lanes) * 100}% + 2px)`,
                    width: `calc(${100 / lanes}% - 4px)`,
                  }}
                  onPointerDown={(e) => beginDrag(block, column.key, e)}
                  onClick={(e) => { if (e.detail === 0 || !dragged.current) onOpen(block, e.currentTarget as HTMLElement); }}
                >
                  <b>{blockWho(block)}</b>
                  <span>{names.service(block.visits[0].service_id)}</span>
                  <small>
                    {blockTime(block, timeFormat)}
                    {blockStatus(block) !== 'confirmed' && `, ${bookingStatusLabel(blockStatus(block))}`}
                  </small>
                </button>
              ))}
              {drag?.column === column.key && (
                <span className="cal-visit cal-visit--ghost" {...statusLook(drag.block)} style={place({ start: drag.start, end: drag.start + Math.max(MIN_DRAWN, drag.block.end - drag.block.start) })}>
                  <b>{clockText(drag.start, timeFormat)}</b>
                  <span>{blockWho(drag.block)}</span>
                </span>
              )}
              {column.day === today && minute >= shown.start && minute < shown.end && (
                <span className="cal-col__now" style={{ top: place({ start: minute, end: minute }).top }} />
              )}
            </div>
          );
        })}
      </div>
    </div>
  );
}

interface FreeTimeProps {
  column: TimeColumn;
  shown: Span;
  first: number;
  timeFormat: string;
  minuteAt: (el: HTMLElement, clientY: number) => number;
  onPick: (minute: number) => void;
}

/** The empty places of a column, all of them one button. */
function FreeTime({ column, shown, first, timeFormat, minuteAt, onPick }: FreeTimeProps) {
  const [at, setAt] = useState(first);
  const keep = (minute: number) => Math.max(shown.start, Math.min(snap(minute), shown.end - SNAP));
  const mark = keep(at);
  const label = sprintf(
    /* translators: 1: time, 2: employee or day. */
    __('New booking at %1$s, %2$s', 'minpin'),
    clockText(mark, timeFormat),
    column.label,
  );
  return (
    <>
      <button
        type="button"
        className="cal-free"
        aria-label={label}
        onPointerMove={(e) => setAt(minuteAt(e.currentTarget as HTMLElement, e.clientY))}
        onKeyDown={(e) => {
          const move = { ArrowUp: -SNAP, ArrowDown: SNAP, PageUp: -60, PageDown: 60 }[e.key];
          if (move === undefined) return;
          e.preventDefault();
          setAt(keep(mark + move));
        }}
        // A click made by the keyboard has no position: it takes the mark.
        onClick={(e) => onPick(e.detail === 0 ? mark : keep(minuteAt(e.currentTarget as HTMLElement, e.clientY)))}
      />
      <span className="cal-free__mark" aria-hidden="true" style={{ top: `calc(var(--hour) * ${(mark - shown.start) / 60})` }}>
        {clockText(mark, timeFormat)}
      </span>
      {/* A changed label of a focused button is not read out by itself. */}
      <span className="visually-hidden" aria-live="polite">{at === first ? '' : clockText(mark, timeFormat)}</span>
    </>
  );
}
