import { __ } from '../../core/i18n.js';
import { Choices } from '../ui/Choices.jsx';
import { Select } from '../ui/Select.jsx';
import styles from '../../styles/field-groups.module.css';

export function LocationSelection({ locations, selectedId, onSelect, disabled, label, dropdown = false }) {
  const about = locations.find((l) => l.id === selectedId)?.description;
  const common = {
    label: label || __('Location', 'minpin'),
    disabled,
    value: selectedId ? String(selectedId) : '',
  };
  const pick = (value) => onSelect(value ? Number(value) : null);
  return (
    <div class={`${styles.group} ${disabled ? styles.groupDisabled : ''}`}>
      {dropdown ? (
        <Select
          {...common}
          placeholder={__('Any location', 'minpin')}
          options={locations.map((l) => ({ value: String(l.id), label: l.name + (l.address ? `, ${l.address}` : '') }))}
          onChange={(e) => pick(e.target.value)}
        />
      ) : (
        <Choices
          {...common}
          options={[{ value: '', label: __('Any location', 'minpin') }, ...locations.map((l) => ({ value: String(l.id), label: l.name, note: l.address }))]}
          onChange={pick}
        />
      )}
      {about && <p class={styles.about}>{about}</p>}
    </div>
  );
}
