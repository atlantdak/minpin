// Text, email and URL settings.
import * as React from 'react';
import { FieldShell, fieldIds, controlAria } from './FieldShell';
import { asText, type SettingsFieldProps } from './types';

export function TextField({ field, value, onChange, onBlur, error, changed, idPrefix, hideReadOnlyNote }: SettingsFieldProps) {
  const ids = fieldIds(idPrefix, field.key);
  const type = field.type === 'email' || field.type === 'url' ? field.type : 'text';
  return (
    <FieldShell field={field} ids={ids} changed={changed} error={error} hideReadOnlyNote={hideReadOnlyNote}>
      <input
        id={ids.control}
        type={type}
        className={error ? 'bk-input bk-input--error' : 'bk-input'}
        value={asText(value)}
        placeholder={field.placeholder ?? field.fallback ?? ''}
        autoComplete="off"
        maxLength={field.max_length ?? undefined}
        disabled={field.read_only}
        aria-required={field.required || undefined}
        {...controlAria(ids, field, error)}
        onChange={(e) => onChange((e.target as HTMLInputElement).value)}
        onBlur={onBlur}
      />
    </FieldShell>
  );
}
