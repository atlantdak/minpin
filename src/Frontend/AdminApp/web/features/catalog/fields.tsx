// Form fields of the catalog screens. Every control has a label tied to it by id, and its help
// and error are announced with it.
import React from 'react';
import { Controller, type Control, type FieldPath, type FieldValues } from 'react-hook-form';
import { __ } from '@wordpress/i18n';

export const fieldId = (name: string) => `minpin-f-${name.replace(/\W+/g, '-')}`;

interface Common<T extends FieldValues> {
  control: Control<T>;
  name: FieldPath<T>;
  label: string;
  help?: string;
  full?: boolean;
  required?: boolean;
}

interface InputProps<T extends FieldValues> extends Common<T> {
  type?: 'text' | 'email' | 'tel' | 'date' | 'number';
  /** `number`: the value is a number; with `nullable` an empty field is null. */
  numeric?: boolean;
  nullable?: boolean;
  min?: number;
  step?: number | string;
  rows?: number;
  placeholder?: string;
  prefix?: string;
  suffix?: string;
  inputMode?: 'decimal' | 'numeric';
  className?: string;
  /** A button beside the control. */
  extra?: React.ReactNode;
}

const describedBy = (id: string, help: unknown, error: unknown) =>
  [error ? `${id}-error` : '', help ? `${id}-help` : ''].filter(Boolean).join(' ') || undefined;

function Shell({ id, label, help, error, full, required, children }: {
  id: string; label: string; help?: string; error?: string; full?: boolean; required?: boolean; children: React.ReactNode;
}) {
  return (
    <div className={`field${full ? ' field--full' : ''}`}>
      <label className={`field__label${required ? ' field__label--required' : ''}`} htmlFor={id}>{label}</label>
      {children}
      {error && <span className="field__error" id={`${id}-error`}>{error}</span>}
      {help && <span className="field__help" id={`${id}-help`}>{help}</span>}
    </div>
  );
}

export function InputField<T extends FieldValues>({
  control, name, label, help, full, required, type = 'text', numeric, nullable, min, step, rows,
  placeholder, prefix, suffix, inputMode, className, extra,
}: InputProps<T>) {
  const id = fieldId(name);
  return (
    <Controller control={control} name={name} render={({ field, fieldState }) => {
      const error = fieldState.error?.message;
      const common = {
        id,
        placeholder,
        className: ['field__input', error ? 'field__input--error' : '', className].filter(Boolean).join(' '),
        'aria-invalid': error ? true : undefined,
        'aria-required': required || undefined,
        'aria-describedby': describedBy(id, help, error),
      };
      const toValue = (raw: string) => (!numeric ? raw : raw === '' && nullable ? null : Number(raw));
      const input = rows ? (
        <textarea {...common} {...field} rows={rows} />
      ) : (
        <input
          {...common}
          {...field}
          value={field.value === null || field.value === undefined ? '' : String(field.value)}
          onChange={(e) => field.onChange(toValue((e.target as HTMLInputElement).value))}
          type={numeric ? 'number' : type}
          min={min}
          step={step ?? (numeric ? 1 : undefined)}
          inputMode={inputMode}
        />
      );
      const boxed = prefix || suffix ? (
        <div className={`field__input-wrap${prefix ? ' field__input-wrap--prefix' : ''}`}>
          {prefix && <span className="field__input-prefix" aria-hidden="true">{prefix}</span>}
          {input}
          {suffix && <span className="field__input-suffix">{suffix}</span>}
        </div>
      ) : input;
      return (
        <Shell id={id} label={label} help={help} error={error} full={full} required={required}>
          {extra ? <div className="cat-with-button">{boxed}{extra}</div> : boxed}
        </Shell>
      );
    }} />
  );
}

export function SelectField<T extends FieldValues>({ control, name, label, help, full, options }: Common<T> & {
  options: [value: string, label: string][];
}) {
  const id = fieldId(name);
  return (
    <Controller control={control} name={name} render={({ field, fieldState }) => (
      <Shell id={id} label={label} help={help} error={fieldState.error?.message} full={full}>
        <select
          id={id}
          className="field__select"
          aria-describedby={describedBy(id, help, fieldState.error)}
          {...field}
        >
          {options.map(([value, text]) => <option key={value} value={value}>{text}</option>)}
        </select>
      </Shell>
    )} />
  );
}

export function ToggleField<T extends FieldValues>({ control, name, label, help, full, on, off }: Common<T> & {
  /** The words beside the switch. */
  on: string;
  off?: string;
}) {
  const id = fieldId(name);
  return (
    <Controller control={control} name={name} render={({ field }) => (
      <div className={`field${full ? ' field--full' : ''}`}>
        <span className="field__label" id={`${id}-label`}>{label}</span>
        <label className="field__toggle-wrap">
          <input
            id={id}
            type="checkbox"
            checked={!!field.value}
            onChange={(e) => field.onChange((e.target as HTMLInputElement).checked)}
            aria-labelledby={`${id}-label ${id}-text`}
            aria-describedby={describedBy(id, help, false)}
          />
          <span className="field__toggle" />
          <span className="field__toggle-label" id={`${id}-text`}>{field.value || !off ? on : off}</span>
        </label>
        {help && <span className="field__help" id={`${id}-help`}>{help}</span>}
      </div>
    )} />
  );
}

/** A caption for a control made of several buttons (the colour picker). */
export function GroupField({ name, label, help, children }: { name: string; label: string; help?: string; children: React.ReactNode }) {
  const id = fieldId(name);
  return (
    <div className="field field--full" role="group" aria-labelledby={`${id}-label`} aria-describedby={describedBy(id, help, false)}>
      <span className="field__label" id={`${id}-label`}>{label}</span>
      {children}
      {help && <span className="field__help" id={`${id}-help`}>{help}</span>}
    </div>
  );
}

interface ChecklistProps {
  options: { id: number; name: string }[];
  value: number[];
  onChange: (ids: number[]) => void;
  labelledBy: string;
}

export function Checklist({ options, value, onChange, labelledBy }: ChecklistProps) {
  return (
    <div className="cat-checks field--full" role="group" aria-labelledby={labelledBy}>
      {options.map((o) => (
        <label key={o.id} className="cat-check">
          <input
            type="checkbox"
            checked={value.includes(o.id)}
            onChange={(e) => onChange((e.target as HTMLInputElement).checked ? [...value, o.id] : value.filter((id) => id !== o.id))}
          />
          <span>{o.name}</span>
        </label>
      ))}
    </div>
  );
}

/** Two columns: what the record is, and beside it what surrounds it. One column on narrow screens. */
export function FormColumns({ main, aside }: { main: React.ReactNode; aside: React.ReactNode }) {
  return (
    <div className="cat-form">
      <div className="cat-form__col">{main}</div>
      <aside className="cat-form__col" aria-label={__('More settings', 'minpin')}>{aside}</aside>
    </div>
  );
}
