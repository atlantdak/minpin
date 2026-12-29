// Color setting: the native picker plus a hex field (both edit one value).
import * as React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { FieldShell, fieldIds, controlAria } from './FieldShell';
import { asText, type SettingsFieldProps } from './types';

/** The native picker only takes #rrggbb: expand #rgb, fall back to black. */
function pickerValue(text: string): string {
  const t = text.trim().toLowerCase();
  if (/^#[0-9a-f]{6}$/.test(t)) return t;
  const short = /^#([0-9a-f])([0-9a-f])([0-9a-f])$/.exec(t);
  if (short) return `#${short[1]}${short[1]}${short[2]}${short[2]}${short[3]}${short[3]}`;
  return '#000000';
}

export function ColorField({ field, value, onChange, onBlur, error, changed, idPrefix, hideReadOnlyNote }: SettingsFieldProps) {
  const ids = fieldIds(idPrefix, field.key);
  const text = asText(value);
  return (
    <FieldShell field={field} ids={ids} changed={changed} error={error} hideReadOnlyNote={hideReadOnlyNote}>
      <span className="clr">
        <input
          type="color"
          value={pickerValue(text)}
          disabled={field.read_only}
          /* translators: %s: the name of a color setting, e.g. "Base color". */
          aria-label={sprintf(__('%s picker', 'minpin'), field.label)}
          onChange={(e) => onChange((e.target as HTMLInputElement).value)}
          onBlur={onBlur}
        />
        <input
          id={ids.control}
          type="text"
          className={error ? 'bk-input bk-input--error mono' : 'bk-input mono'}
          value={text}
          maxLength={7}
          spellCheck={false}
          autoComplete="off"
          placeholder={field.placeholder ?? field.fallback ?? ''}
          disabled={field.read_only}
          {...controlAria(ids, field, error)}
          onChange={(e) => onChange((e.target as HTMLInputElement).value)}
          onBlur={onBlur}
        />
      </span>
    </FieldShell>
  );
}
