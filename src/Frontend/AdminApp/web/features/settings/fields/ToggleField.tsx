// On/off setting: the switch with its label and help beside it.
import * as React from 'react';
import { FieldShell, fieldIds, ChangedDot, controlAria } from './FieldShell';
import type { SettingsFieldProps } from './types';

export function ToggleField({ field, value, onChange, onBlur, error, changed, idPrefix, hideReadOnlyNote }: SettingsFieldProps) {
  const ids = fieldIds(idPrefix, field.key);
  return (
    <FieldShell field={field} ids={ids} changed={changed} error={error} hideReadOnlyNote={hideReadOnlyNote} labelMode="none" showHelp={false} full>
      <label className="field__toggle-wrap set-tgl" htmlFor={ids.control}>
        <input
          type="checkbox"
          id={ids.control}
          checked={value === true}
          disabled={field.read_only}
          aria-labelledby={ids.label}
          {...controlAria(ids, field, error)}
          onChange={(e) => onChange((e.target as HTMLInputElement).checked)}
          onBlur={onBlur}
        />
        <span className="field__toggle" aria-hidden="true" />
        <span className="set-tgl__txt">
          <b id={ids.label}>
            {field.label}
            {changed ? <ChangedDot /> : null}
          </b>
          {field.help ? <small id={ids.help}>{field.help}</small> : null}
        </span>
      </label>
    </FieldShell>
  );
}
