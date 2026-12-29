import { useFieldId } from '../../hooks/useFieldId.js';
import { Icon } from './Icon.jsx';
import styles from '../../styles/choices.module.css';

/**
 * One of several, all in view: radio buttons drawn as cards or as small chips.
 *
 * @param {{
 *   label: string, value: string, chips?: boolean, disabled?: boolean, onChange: (value: string) => void,
 *   options: Array<{value: string, label: string, note?: string, image?: string, icon?: string}>,
 * }} props
 */
export function Choices({ label, options, value, onChange, chips = false, disabled = false }) {
  const name = useFieldId();
  return (
    <fieldset class={styles.choices} disabled={disabled}>
      <legend class={styles.legend}>{label}</legend>
      <div class={chips ? styles.chips : styles.cards}>
        {options.map((option) => (
          <label key={option.value} class={chips ? styles.chip : styles.card}>
            <input class={styles.radio} type="radio" name={name} value={option.value} checked={option.value === value} onChange={() => onChange(option.value)} />
            {option.image && <img class={styles.photo} src={option.image} alt="" loading="lazy" />}
            {!option.image && option.icon && <span class={styles.photo}><Icon name={option.icon} /></span>}
            <span class={styles.text}>
              <span class={styles.name}>{option.label}</span>
              {option.note && <span class={styles.note}>{option.note}</span>}
            </span>
          </label>
        ))}
      </div>
    </fieldset>
  );
}
