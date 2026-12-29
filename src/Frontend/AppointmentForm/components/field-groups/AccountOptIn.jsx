import { __ } from '../../core/i18n.js';
import { useFieldId } from '../../hooks/useFieldId.js';
import styles from '../../styles/account-opt-in.module.css';

/** The words are true for every address: they must not tell whether it has an account already. */
export function AccountOptIn({ checked, onChange }) {
  const hintId = useFieldId();
  return (
    <div class={styles.wrap}>
      <label class={styles.label}>
        <input type="checkbox" checked={checked} aria-describedby={hintId} onChange={(e) => onChange(e.target.checked)} />
        <span>{__('Create an account for me', 'minpin')}</span>
      </label>
      <p id={hintId} class={styles.hint}>
        {__('See your bookings on this site. If this email is new here, we’ll send you a link to choose a password.', 'minpin')}
      </p>
    </div>
  );
}
