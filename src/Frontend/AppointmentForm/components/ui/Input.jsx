import { useFieldId } from '../../hooks/useFieldId.js';
import styles from '../../styles/ui.module.css';

export function Input({ label, error, id, ...props }) {
  const ownId = useFieldId();
  const inputId = id || ownId;
  return (
    <div class={styles.fieldGroup}>
      {label && <label class={`${styles.label} ${props.required ? styles.required : ''}`} for={inputId}>{label}</label>}
      <input
        id={inputId}
        class={`${styles.input} ${error ? styles.inputError : ''}`}
        aria-invalid={error ? 'true' : undefined}
        aria-describedby={error ? `${inputId}-error` : undefined}
        {...props}
      />
      {error && <p id={`${inputId}-error`} class={styles.errorText}>{error}</p>}
    </div>
  );
}
