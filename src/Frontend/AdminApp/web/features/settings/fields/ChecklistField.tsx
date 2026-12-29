// Several choices from a list, as checkboxes. A long list scrolls inside its box.
import * as React from 'react';
import { __ } from '@wordpress/i18n';
import { stringsOf } from '@core/schemas/settings.schema';
import { FieldShell, controlAria, fieldIds } from './FieldShell';
import type { SettingsFieldProps } from './types';

export function ChecklistField({ field, value, onChange, onBlur, error, changed, idPrefix, hideReadOnlyNote, emptyText }: SettingsFieldProps) {
  const ids = fieldIds(idPrefix, field.key);
  const chosen = stringsOf(value);
  const toggle = (option: string, on: boolean) =>
    onChange(field.options.map((o) => o.value).filter((v) => (v === option ? on : chosen.includes(v))));

  return (
    <FieldShell field={field} ids={ids} changed={changed} error={error} hideReadOnlyNote={hideReadOnlyNote} labelMode="heading" full>
      {field.options.length === 0 ? (
        <div className="set-pempty">{emptyText ?? __('Nothing here yet.', 'minpin')}</div>
      ) : (
        <div id={ids.control} className="set-checks" role="group" aria-labelledby={ids.label} {...controlAria(ids, field, error)}>
          {field.options.map((option) => (
            <label key={option.value} className="set-checks__it">
              <input
                type="checkbox"
                checked={chosen.includes(option.value)}
                disabled={field.read_only}
                onChange={(e) => toggle(option.value, (e.target as HTMLInputElement).checked)}
                onBlur={onBlur}
              />
              <span>{option.label}</span>
            </label>
          ))}
        </div>
      )}
    </FieldShell>
  );
}
