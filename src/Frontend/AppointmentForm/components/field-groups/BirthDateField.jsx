import { useMemo } from 'preact/hooks';
import { __, locale } from '../../core/i18n.js';
import { AUTOFILL, months, partOrder, partsOf, withPart } from '../../../shared/birthDate.ts';
import ui from '../../styles/ui.module.css';
import styles from '../../styles/addon-fields.module.css';

export function BirthDateField({ id, name, notes, answer, about, wrong, target, onChange }) {
  const parts = partsOf(answer);
  const monthNames = useMemo(() => months(locale), []);
  const order = useMemo(() => partOrder(locale), []);
  const names = { day: __('Day', 'minpin'), month: __('Month', 'minpin'), year: __('Year', 'minpin') };
  const control = (part) => ({
    id: `${id}-${part}`,
    class: `${ui.input} ${wrong ? ui.inputError : ''}`,
    value: parts[part],
    autoComplete: AUTOFILL[part],
    'aria-invalid': wrong ? 'true' : undefined,
    'data-wrong': part === order[0] ? target : undefined,
  });
  return (
    <fieldset class={styles.group} {...about}>
      <legend class={ui.label}>{name}</legend>
      <div class={styles.date}>
        {order.map((part) => (
          <div key={part} class={styles[part]}>
            <label class={styles.partLabel} for={`${id}-${part}`}>{names[part]}</label>
            {part === 'month' ? (
              <select {...control(part)} onChange={(e) => onChange(withPart(answer, part, e.target.value))}>
                <option value="" />
                {monthNames.map(({ value, label }) => <option key={value} value={value}>{label}</option>)}
              </select>
            ) : (
              <input
                {...control(part)} type="text" inputMode="numeric" maxLength={part === 'year' ? 4 : 2}
                onInput={(e) => {
                  const next = withPart(answer, part, e.target.value);
                  e.target.value = partsOf(next)[part]; // a letter changes nothing, so nothing would redraw it
                  onChange(next);
                }}
              />
            )}
          </div>
        ))}
      </div>
      {notes}
    </fieldset>
  );
}
