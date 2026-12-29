import { useEffect, useMemo, useState } from 'preact/hooks';
import { __, locale } from '../../core/i18n.js';
import { Icon } from './Icon.jsx';
import styles from '../../styles/calendar.module.css';

const DAY = 86400000;
const format = (options) => new Intl.DateTimeFormat(locale, { ...options, timeZone: 'UTC' });
const weekday = format({ weekday: 'short' });
const month = format({ month: 'long', year: 'numeric' });
const full = format({ dateStyle: 'full' });

const utc = (ymd) => Date.parse(`${ymd}T00:00:00Z`);
const ymd = (time) => new Date(time).toISOString().slice(0, 10);

function weekOf(date, weekStart) {
  const time = utc(date);
  return time - ((new Date(time).getUTCDay() - weekStart + 7) % 7) * DAY;
}

/** The calendar in the height of one row. The same props as Calendar. */
export function WeekStrip({ today, selectedDate, onDateSelect, availableDates = [], onMonthChange, focusDate, weekStart = 1 }) {
  const [start, setStart] = useState(() => weekOf(selectedDate || today, weekStart));
  useEffect(() => {
    const date = selectedDate || focusDate;
    if (date) setStart(weekOf(date, weekStart));
  }, [selectedDate, focusDate]);
  const free = useMemo(() => new Set(availableDates), [availableDates]);
  const days = Array.from({ length: 7 }, (_, i) => start + i * DAY);

  function move(weeks) {
    const next = start + weeks * 7 * DAY;
    setStart(next);
    // The month most of the week is in, when it is another one.
    const middle = new Date(next + 3 * DAY);
    const before = new Date(start + 3 * DAY);
    const end = new Date(next + 6 * DAY);
    const shown = weeks > 0 ? end : middle;
    if (shown.getUTCMonth() !== before.getUTCMonth()) onMonthChange?.(shown.getUTCFullYear(), shown.getUTCMonth());
  }

  return (
    <div class={styles.week}>
      <div class={styles.header}>
        <span class={styles.monthTitle}>{month.format(days[3])}</span>
        <span class={styles.navs}>
          <button class={styles.navBtn} type="button" disabled={days[0] <= utc(today)} onClick={() => move(-1)} aria-label={__('Previous week', 'minpin')}><Icon name="left" /></button>
          <button class={styles.navBtn} type="button" onClick={() => move(1)} aria-label={__('Next week', 'minpin')}><Icon name="right" /></button>
        </span>
      </div>
      <div class={styles.strip}>
        {days.map((time) => {
          const date = ymd(time);
          const selected = date === selectedDate;
          const selectable = free.has(date) && date >= today;
          return (
            <button
              key={date} type="button" disabled={!selectable && !selected}
              aria-pressed={selected} aria-label={full.format(time)}
              class={[styles.stripDay, selectable ? styles.dayAvailable : '', selected ? styles.daySelected : ''].filter(Boolean).join(' ')}
              onClick={() => selectable && onDateSelect(date)}
            >
              <span class={styles.stripName}>{weekday.format(time)}</span>
              <span class={styles.stripNumber}>{new Date(time).getUTCDate()}</span>
            </button>
          );
        })}
      </div>
    </div>
  );
}
