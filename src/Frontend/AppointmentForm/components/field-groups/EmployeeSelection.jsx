import { __, sprintf } from '../../core/i18n.js';
import { Choices } from '../ui/Choices.jsx';
import { Select } from '../ui/Select.jsx';
import { ownTerms, priceFor } from '../../core/own-terms.js';
import { priceLabel } from '../../core/price-calculator.js';
import styles from '../../styles/field-groups.module.css';

/** What this employee asks and needs for the service, where it is not the usual. */
function termsOf(person, service, settings) {
  const own = ownTerms(service, person.id);
  return own ? [
    own.duration_minutes && sprintf(/* translators: %d: minutes. */ __('%d min', 'minpin'), own.duration_minutes),
    own.price && settings && priceLabel(priceFor(service, person.id), settings),
  ].filter(Boolean).join(', ') : '';
}

export function EmployeeSelection({ employees, service, settings, selectedId, onSelect, disabled, label, dropdown = false }) {
  const chosen = employees.find((e) => e.id === selectedId);
  const about = chosen?.bio;
  const common = {
    label: label || __('Employee', 'minpin'),
    disabled,
    value: selectedId ? String(selectedId) : '',
  };
  const any = { value: '', label: __('Any available', 'minpin') };
  const pick = (value) => onSelect(value ? Number(value) : null);
  return (
    <div class={`${styles.group} ${disabled ? styles.groupDisabled : ''}`}>
      {dropdown ? (
        <Select
          {...common}
          options={[any, ...employees.map((e) => {
            const terms = termsOf(e, service, settings);
            return { value: String(e.id), label: terms ? `${e.name} (${terms})` : e.name };
          })]}
          onChange={(e) => pick(e.target.value)}
        />
      ) : (
        <Choices
          {...common}
          options={[{ ...any, icon: 'people' }, ...employees.map((e) => ({
            value: String(e.id), label: e.name, note: termsOf(e, service, settings), image: e.avatar_url || undefined,
          }))]}
          onChange={pick}
        />
      )}
      {about && <p class={styles.about}>{about}</p>}
    </div>
  );
}
