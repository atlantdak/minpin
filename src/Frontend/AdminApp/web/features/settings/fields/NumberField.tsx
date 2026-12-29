// Whole-number setting. Digits become a number; anything else stays text so
// validateField can say what is wrong with it.
import * as React from 'react';
import { FieldShell, fieldIds, controlAria } from './FieldShell';
import { asText, type SettingsFieldProps } from './types';

const WHOLE = /^-?\d+$/;

export function NumberField({ field, value, onChange, onBlur, error, changed, idPrefix, hideReadOnlyNote }: SettingsFieldProps) {
  const ids = fieldIds(idPrefix, field.key);
  const input = (
    <input
      id={ids.control}
      type="text"
      inputMode="numeric"
      className={error ? 'bk-input bk-input--error' : 'bk-input'}
      value={asText(value)}
      disabled={field.read_only}
      aria-required={field.required || undefined}
      {...controlAria(ids, field, error)}
      onChange={(e) => {
        const text = (e.target as HTMLInputElement).value.trim();
        onChange(WHOLE.test(text) ? Number.parseInt(text, 10) : (e.target as HTMLInputElement).value);
      }}
      onBlur={onBlur}
    />
  );
  return (
    <FieldShell field={field} ids={ids} changed={changed} error={error} hideReadOnlyNote={hideReadOnlyNote}>
      {field.unit ? (
        <span className="set-affix">
          {input}
          <span className="set-affix__s">{field.unit}</span>
        </span>
      ) : (
        input
      )}
    </FieldShell>
  );
}
