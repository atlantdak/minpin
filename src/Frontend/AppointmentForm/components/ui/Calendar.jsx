import { useState, useMemo, useEffect } from 'preact/hooks';
import { __, locale } from '../../core/i18n.js';
import { Icon } from './Icon.jsx';
import styles from '../../styles/calendar.module.css';

const inUtc = (options) => new Intl.DateTimeFormat(locale, { ...options, timeZone: 'UTC' });
const weekday = inUtc({ weekday: 'short' });
const month = inUtc({ month: 'long' });
// From Sunday, as Date.getDay(): 7 January 2024 was one.
const DAY_NAMES = Array.from({ length: 7 }, (_, i) => weekday.format(Date.UTC(2024, 0, 7 + i)));
const MONTH_NAMES = Array.from({ length: 12 }, (_, i) => {
  const name = month.format(Date.UTC(2024, i, 1));
  return name.charAt(0).toLocaleUpperCase(locale) + name.slice(1);
});

function getMonthDays(year, month, weekStart, today) {
  const firstDay = new Date(year, month, 1);
  const lastDay = new Date(year, month + 1, 0);
  const startDow = (firstDay.getDay() - weekStart + 7) % 7;
  const days = [];
  // The weeks of this month that are over would only take room.
  const isNow = today.startsWith(toDateStr(year, month, 1).slice(0, 7));
  const over = isNow ? Math.max(0, Math.floor((startDow + Number(today.slice(8)) - 1) / 7) * 7 - startDow) : 0;
  if (over === 0) for (let i = 0; i < startDow; i++) days.push(null);
  for (let d = over + 1; d <= lastDay.getDate(); d++) days.push(d);
  return days;
}

function toDateStr(year, month, day) {
  return `${year}-${String(month + 1).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
}

/** @param {{ today: string, weekStart?: number }} props today — 'YYYY-MM-DD' in the site timezone; weekStart — 0 is Sunday */
export function Calendar({ today, selectedDate, onDateSelect, availableDates = [], onMonthChange, focusDate, weekStart = 1 }) {
  const [startYear, startMonth] = (selectedDate || today).split('-').map(Number);
  const [viewYear, setViewYear] = useState(startYear);
  const [viewMonth, setViewMonth] = useState(startMonth - 1);

  useEffect(() => {
    if (!focusDate) return;
    const [y, m] = focusDate.split('-').map(Number);
    setViewYear(y);
    setViewMonth(m - 1);
  }, [focusDate]);

  const days = useMemo(() => getMonthDays(viewYear, viewMonth, weekStart, today), [viewYear, viewMonth, weekStart, today]);
  const availSet = useMemo(() => new Set(availableDates), [availableDates]);

  function navigate(delta) {
    let m = viewMonth + delta;
    let y = viewYear;
    if (m > 11) { m = 0; y++; }
    if (m < 0) { m = 11; y--; }
    setViewMonth(m);
    setViewYear(y);
    onMonthChange?.(y, m);
  }

  return (
    <div class={styles.calendar}>
      <div class={styles.header}>
        <span class={styles.monthTitle}>{MONTH_NAMES[viewMonth]} {viewYear}</span>
        <span class={styles.navs}>
        <button class={styles.navBtn} onClick={() => navigate(-1)} type="button" aria-label={__('Previous month', 'minpin')}><Icon name="left" /></button>
        <button class={styles.navBtn} onClick={() => navigate(1)} type="button" aria-label={__('Next month', 'minpin')}><Icon name="right" /></button>
        </span>
      </div>
      <div class={styles.grid}>
        {DAY_NAMES.map((_, i) => DAY_NAMES[(i + weekStart) % 7]).map((d) => <div key={d} class={styles.dayName}>{d}</div>)}
        {days.map((day, i) => {
          if (day === null) return <div key={`e${i}`} class={styles.dayEmpty} />;
          const dateStr = toDateStr(viewYear, viewMonth, day);
          const isToday = dateStr === today;
          const isSelected = dateStr === selectedDate;
          const isAvailable = availSet.has(dateStr);
          const isSelectable = isAvailable && dateStr >= today;
          const cls = [
            styles.day,
            !isSelectable && !isSelected ? styles.dayDisabled : '',
            isAvailable ? styles.dayAvailable : '',
            isSelected ? styles.daySelected : '',
            isToday && !isSelected ? styles.dayToday : '',
          ].filter(Boolean).join(' ');
          return (
            <button key={dateStr} type="button" class={cls}
              disabled={!isSelectable && !isSelected}
              aria-pressed={isSelected}
              onClick={() => isSelectable && onDateSelect(dateStr)}>
              {day}
            </button>
          );
        })}
      </div>
    </div>
  );
}
