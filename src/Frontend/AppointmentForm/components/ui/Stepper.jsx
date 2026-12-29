import { __ } from '../../core/i18n.js';
import { useFieldId } from '../../hooks/useFieldId.js';
import styles from '../../styles/ui.module.css';

/** A small whole number between two limits. */
export function Stepper({ label, value, min, max, onChange }) {
  const id = useFieldId();
  // Not `disabled`: at the limit the button would lose the keyboard.
  const step = (by, name, sign) => {
    const next = value + by;
    const isLimit = next < min || next > max;
    return (
      <button type="button" class={styles.stepperButton} aria-label={name} aria-disabled={isLimit} onClick={() => !isLimit && onChange(next)}>{sign}</button>
    );
  };
  return (
    <div class={styles.stepper} role="group" aria-labelledby={id}>
      <span id={id} class={styles.stepperLabel}>{label}</span>
      {step(-1, __('Fewer', 'minpin'), '−')}
      <output class={styles.stepperValue} aria-live="polite">{value}</output>
      {step(1, __('More', 'minpin'), '+')}
    </div>
  );
}
