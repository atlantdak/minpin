// A labelled one-line input with a hint or an error under it.
import * as React from 'react';

export interface TextFieldProps {
  id: string;
  label: string;
  value: string;
  onChange: (value: string) => void;
  type?: 'text' | 'email' | 'password';
  help?: string;
  error?: string | null;
  autoComplete?: string;
  disabled?: boolean;
}

export function TextField({ id, label, value, onChange, type = 'text', help, error, autoComplete = 'off', disabled }: TextFieldProps) {
  const note = error || help;
  return (
    <div className="field">
      <label className="field__label" htmlFor={id}>{label}</label>
      <input
        id={id}
        className="field__input"
        type={type}
        value={value}
        autoComplete={autoComplete}
        disabled={disabled}
        aria-invalid={error ? true : undefined}
        aria-describedby={note ? `${id}-note` : undefined}
        onChange={(event) => onChange((event.target as HTMLInputElement).value)}
      />
      {note ? <span id={`${id}-note`} role={error ? 'alert' : undefined} className={error ? 'field__error' : 'field__help'}>{note}</span> : null}
    </div>
  );
}
