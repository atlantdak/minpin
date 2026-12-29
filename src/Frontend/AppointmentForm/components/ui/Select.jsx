import { useFieldId } from '../../hooks/useFieldId.js';
import styles from '../../styles/ui.module.css';

export function Select({ label, error, options = [], placeholder, id, value, ...props }) {
  const ownId = useFieldId();
  const selectId = id || ownId;
  // A value whose option is already gone would leave the field blank, and Preact does not
  // repair it afterwards: '' equals the DOM value of a select with nothing selected.
  const known = options.some((opt) => opt.value === value) ? value : '';
  return (
    <div class={styles.fieldGroup}>
      {label && <label class={styles.label} for={selectId}>{label}</label>}
      <select id={selectId} value={known} class={`${styles.input} ${error ? styles.inputError : ''}`} {...props}>
        {placeholder && <option value="">{placeholder}</option>}
        {options.map((opt) => (
          <option key={opt.value} value={opt.value}>{opt.label}</option>
        ))}
      </select>
      {error && <p class={styles.errorText}>{error}</p>}
    </div>
  );
}
