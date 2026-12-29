// One of a few options, drawn as cards (title + explanation). Arrow keys move
// between them natively because they are real radios.
import * as React from 'react';
import { FieldShell, fieldIds, controlAria } from './FieldShell';
import { asText, type RadioCardsProps, type SettingsFieldProps } from './types';

export function RadioCardsField({
  field,
  value,
  onChange,
  onBlur,
  error,
  changed,
  idPrefix,
  hideReadOnlyNote,
  labelledBy,
  optionDecor,
}: SettingsFieldProps & RadioCardsProps) {
  const ids = fieldIds(idPrefix, field.key);
  const text = asText(value);
  return (
    <FieldShell
      field={field}
      ids={ids}
      changed={changed}
      error={error}
      hideReadOnlyNote={hideReadOnlyNote}
      labelMode={labelledBy ? 'none' : 'heading'}
      full
    >
      <div
        id={ids.control}
        className="rcards"
        role="radiogroup"
        aria-labelledby={labelledBy ?? ids.label}
        {...controlAria(ids, field, error)}
      >
        {field.options.map((option, i) => {
          const decor = optionDecor?.(option) ?? null;
          const description = decor?.description !== undefined ? decor.description : option.description;
          return (
            <label
              className={decor?.className ? `rcard ${decor.className}` : 'rcard'}
              key={option.value}
              htmlFor={`${ids.control}-${i}`}
            >
              <input
                type="radio"
                id={`${ids.control}-${i}`}
                name={ids.control}
                value={option.value}
                checked={option.value === text}
                disabled={field.read_only}
                onChange={() => onChange(option.value)}
                onBlur={onBlur}
              />
              <span className="rcard__dot" aria-hidden="true" />
              <span className="rcard__txt">
                <b>
                  {option.label}
                  {decor?.badge ?? null}
                </b>
                {description ? <small>{description}</small> : null}
              </span>
            </label>
          );
        })}
      </div>
    </FieldShell>
  );
}
