import { __ } from '../../core/i18n.js';
import styles from '../../styles/time-slots.module.css';

/** With more times than this they are easier to find by the part of the day. */
const MANY = 8;

function partsOf(slots) {
  const parts = [
    [__('Morning', 'minpin'), (hour) => hour < 12],
    [__('Afternoon', 'minpin'), (hour) => hour >= 12 && hour < 17],
    [__('Evening', 'minpin'), (hour) => hour >= 17],
  ].map(([name, has]) => [name, slots.filter((slot) => has(Number(slot.time.slice(0, 2))))]);
  return parts.filter(([, some]) => some.length > 0);
}

/** @param {{ labelOf?: (slot: object) => string, isRange?: boolean }} props isRange — the labels are "10:00 – 11:00"; plain — without the parts of the day */
export function TimeSlotGrid({ slots, selectedTime, onTimeSelect, labelOf = (slot) => slot.time, isRange = false, plain = false }) {
  if (!slots || slots.length === 0) {
    return <div class={styles.empty}>{__('No available time slots for this date', 'minpin')}</div>;
  }
  const parts = slots.length > MANY && !plain ? partsOf(slots) : [];
  const grid = (some) => (
    <div class={`${styles.grid} ${isRange ? styles.ranges : ''}`}>
      {some.map((slot) => (
        <button key={slot.time} type="button"
          aria-pressed={slot.time === selectedTime}
          class={`${styles.slot} ${slot.time === selectedTime ? styles.slotSelected : ''}`}
          onClick={() => onTimeSelect(slot)}>
          {labelOf(slot)}
        </button>
      ))}
    </div>
  );

  return parts.length > 1 ? parts.map(([name, some]) => (
    <div key={name} class={styles.part}>
      <div class={styles.partName}>{name}</div>
      {grid(some)}
    </div>
  )) : grid(slots);
}
