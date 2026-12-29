// A date of birth typed in three parts, as in the booking form.
import React from 'react';
import { __ } from '@wordpress/i18n';
import { months, partOrder, partsOf, withPart, type DatePart } from '../../../../shared/birthDate';
import { useOptionalBootPayload } from '@web/providers/BootProvider';

interface Props {
  id: string;
  label: string;
  notes: React.ReactNode;
  answer: unknown;
  describedBy?: string;
  wrong: boolean;
  onChange: (answer: string) => void;
}

export function BirthDateQuestion({ id, label, notes, answer, describedBy, wrong, onChange }: Props) {
  const locale = useOptionalBootPayload()?.env.localeBcp47;
  const parts = partsOf(answer);
  const names: Record<DatePart, string> = { day: __('Day', 'minpin'), month: __('Month', 'minpin'), year: __('Year', 'minpin') };
  // Someone else's birthday: the browser must not offer the admin's own.
  const control = (part: DatePart) => ({ id: `${id}-${part}`, value: parts[part], autoComplete: 'off', 'aria-invalid': wrong || undefined });
  return (
    <fieldset className="field nb-questions__group" aria-describedby={describedBy}>
      <legend className="field__label">{label}</legend>
      <div className="nb-birth">
        {partOrder(locale).map((part) => (
          <div key={part} className={`nb-birth__${part}`}>
            <label className="field__help" htmlFor={`${id}-${part}`}>{names[part]}</label>
            {part === 'month' ? (
              <select {...control(part)} className="bk-select" onChange={(e) => onChange(withPart(answer, part, (e.target as HTMLSelectElement).value))}>
                <option value="" />
                {months(locale).map((month) => <option key={month.value} value={month.value}>{month.label}</option>)}
              </select>
            ) : (
              <input
                {...control(part)}
                className={`bk-input${wrong ? ' bk-input--error' : ''}`}
                type="text"
                inputMode="numeric"
                maxLength={part === 'year' ? 4 : 2}
                onInput={(e) => onChange(withPart(answer, part, (e.target as HTMLInputElement).value))}
              />
            )}
          </div>
        ))}
      </div>
      {notes}
    </fieldset>
  );
}
