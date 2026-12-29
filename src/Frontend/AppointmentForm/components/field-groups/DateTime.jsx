import { __ } from '../../core/i18n.js';
import { useEffect } from 'preact/hooks';
import { Calendar } from '../ui/Calendar.jsx';
import { WeekStrip } from '../ui/WeekStrip.jsx';
import { TimeSlotGrid } from '../ui/TimeSlotGrid.jsx';
import { Spinner } from '../ui/Spinner.jsx';
import { Stepper } from '../ui/Stepper.jsx';
import { timeLabel } from '../../core/time.js';
import styles from '../../styles/field-groups.module.css';

/**
 * openedMonth — 'YYYY-MM' the customer has paged to, if any.
 * people — {label, value, min, max} of a service for a group: the times shown have room for all of them.
 */
export function DateTime({
  today, getDatesWithSlots, getSlotsForDate, selectedDate, selectedTime,
  onDateSelect, onTimeSelect, onMonthChange, openedMonth, loading, disabled,
  settings = {}, title, endOf, people, onPeople, calendar = 'month',
}) {
  // Sorted ascending so "nearest available date" means earliest by calendar
  // date, not whatever order the store happens to produce.
  const availDates = [...getDatesWithSlots()].sort();
  // Preselect only a day the customer can see: once they have paged, the calendar stays put.
  const firstDate = openedMonth ? availDates.find((d) => d.startsWith(openedMonth)) : availDates[0];
  const Days = calendar === 'week' ? WeekStrip : Calendar;
  const timeSlots = selectedDate ? getSlotsForDate(selectedDate) : [];

  useEffect(() => {
    if (!loading && !selectedDate && firstDate) {
      onDateSelect(firstDate);
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [selectedDate, firstDate, loading]);

  return (
    <div class={`${styles.group} ${disabled ? styles.groupDisabled : ''}`}>
      <h3 class={styles.groupTitle} data-own={title ? '' : undefined}>{title || __('Pick Date & Time', 'minpin')}</h3>
      {people && <Stepper {...people} onChange={onPeople} />}
      <div class={calendar === 'week' ? undefined : styles.when}>
      <Days
        today={today} weekStart={settings.week_start}
        selectedDate={selectedDate} onDateSelect={onDateSelect}
        availableDates={availDates} onMonthChange={onMonthChange}
        focusDate={!selectedDate && !openedMonth ? firstDate : undefined}
      />
      <div class={styles.times}>
      {loading && <Spinner center />}
      {!loading && !disabled && availDates.length === 0 && (
        <p class={styles.note} role="status">
          {people
            ? __('No free times for this many people here. Try another month or fewer people.', 'minpin')
            : __('No free times here. Try another month, or contact us to find a time.', 'minpin')}
        </p>
      )}
      {selectedDate && !loading && (
        <TimeSlotGrid
          slots={timeSlots} selectedTime={selectedTime} onTimeSelect={onTimeSelect} isRange={settings.show_end_time} plain={calendar === 'week'}
          labelOf={(slot) => timeLabel(slot.time, settings.show_end_time ? endOf(slot) : null, settings)}
        />
      )}
      </div>
      </div>
    </div>
  );
}
