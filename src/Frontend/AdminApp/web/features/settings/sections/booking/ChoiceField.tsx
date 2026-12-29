// A plain <select> whose choices the Booking section words itself — each with
// a live example ("Comma — 1,234", "2 — 1234.50"). A number field chooses
// numbers: the value goes to the draft as a number, so choosing the saved
// value again leaves no change and the server gets what it expects.
import * as React from 'react';
import type { SettingField } from '@core/schemas/settings.schema';
import { FieldShell, controlAria, fieldIds } from '../../fields/FieldShell';
import { asText, type SettingsFieldProps } from '../../fields/types';

export interface Choice {
  value: string;
  label: string;
}

export interface ChoiceFieldProps extends SettingsFieldProps {
  choices: Choice[];
  /** Under the select, before the error (e.g. a live hint). */
  children?: React.ReactNode;
}

/** The choices of a number field from its min..max, with the saved value kept listed. */
export function numberRange(field: SettingField, current: unknown): number[] {
  const min = field.min ?? 0;
  const max = field.max ?? min;
  const out: number[] = [];
  for (let n = min; n <= max; n++) out.push(n);
  if (typeof current === 'number' && !out.includes(current)) out.push(current);
  return out;
}

export function ChoiceField({
  field,
  value,
  onChange,
  onBlur,
  error,
  changed,
  idPrefix,
  hideReadOnlyNote,
  choices,
  children,
}: ChoiceFieldProps) {
  const ids = fieldIds(idPrefix, field.key);
  const current = asText(value);
  const listed = choices.some((c) => c.value === current);
  return (
    <FieldShell field={field} ids={ids} changed={changed} error={error} hideReadOnlyNote={hideReadOnlyNote}>
      <select
        id={ids.control}
        className={error ? 'bk-select bk-input--error' : 'bk-select'}
        value={current}
        disabled={field.read_only}
        {...controlAria(ids, field, error)}
        onChange={(e) => {
          const next = (e.target as HTMLSelectElement).value;
          onChange(field.type === 'number' ? Number(next) : next);
        }}
        onBlur={onBlur}
      >
        {listed ? null : <option value={current}>{current}</option>}
        {choices.map((c) => (
          <option key={c.value} value={c.value}>
            {c.label}
          </option>
        ))}
      </select>
      {children}
    </FieldShell>
  );
}
