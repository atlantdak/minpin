// A list of short strings (trusted proxies): rows with a remove button and a
// field to add one more. Input mistakes show at the add field, not the list.
import * as React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { stringsOf } from '@core/schemas/settings.schema';
import { Button } from '@web/components/ui/Button';
import { IconPlus, IconX } from '@web/components/ui/Icons';
import { FieldShell, FieldError, fieldIds, describedByOf } from './FieldShell';
import type { NormalizeItem, SettingsFieldProps } from './types';

const byTrim: NormalizeItem = (raw) => ({ ok: true, value: raw.trim() });

export function ListField({
  field,
  value,
  onChange,
  onBlur,
  error,
  changed,
  idPrefix,
  hideReadOnlyNote,
  hideLabel,
  normalizeItem = byTrim,
  emptyText,
}: SettingsFieldProps) {
  const ids = fieldIds(idPrefix, field.key);
  const items = stringsOf(value);
  const [draft, setDraft] = React.useState('');
  const [inputError, setInputError] = React.useState<string | null>(null);
  const atLimit = field.max_items !== null && items.length >= field.max_items;
  const locked = field.read_only;
  const inputErrorId = `${ids.control}-input-error`;
  const limitId = `${ids.control}-limit`;

  const add = () => {
    if (locked || atLimit) return;
    const result = normalizeItem(draft);
    if (!result.ok) {
      setInputError(result.error);
      return;
    }
    if (result.value === '') return;
    if (items.includes(result.value)) {
      /* translators: %s: the entry that is already in the list. */
      setInputError(sprintf(__('%s is already in the list.', 'minpin'), result.value));
      return;
    }
    onChange([...items, result.value]);
    setDraft('');
    setInputError(null);
  };

  const describedBy = [describedByOf(ids, field, error), inputError ? inputErrorId : null, atLimit ? limitId : null]
    .filter(Boolean)
    .join(' ');

  return (
    <FieldShell field={field} ids={ids} changed={changed} error={error} hideReadOnlyNote={hideReadOnlyNote} hideLabel={hideLabel} labelMode="heading" full>
      {items.length > 0 ? (
        <ul className="set-plist" aria-labelledby={ids.label}>
          {items.map((item) => (
            <li className="set-prow" key={item}>
              <span className="mono">{item}</span>
              <button
                type="button"
                className="set-prow__rm"
                disabled={locked}
                /* translators: %s: the entry to remove, e.g. an IP address. */
                aria-label={sprintf(__('Remove %s', 'minpin'), item)}
                onClick={() => onChange(items.filter((x) => x !== item))}
              >
                <IconX size={16} />
              </button>
            </li>
          ))}
        </ul>
      ) : (
        <div className="set-pempty">{emptyText ?? __('Nothing here yet.', 'minpin')}</div>
      )}
      <label className="field__label set-field__label" htmlFor={ids.control}>
        {field.item_label ?? field.label}
      </label>
      <div className="set-row2">
        <input
          id={ids.control}
          type="text"
          className={inputError ? 'bk-input bk-input--error mono' : 'bk-input mono'}
          value={draft}
          placeholder={field.placeholder ?? ''}
          spellCheck={false}
          autoComplete="off"
          disabled={locked}
          aria-invalid={inputError || error ? 'true' : undefined}
          aria-describedby={describedBy || undefined}
          onChange={(e) => {
            setDraft((e.target as HTMLInputElement).value);
            if (inputError) setInputError(null);
          }}
          onKeyDown={(e) => {
            if (e.key === 'Enter') {
              e.preventDefault();
              add();
            }
          }}
          onBlur={onBlur}
        />
        <Button variant="outline" size="sm" disabled={locked || atLimit} onClick={add}>
          <IconPlus size={16} />
          {__('Add', 'minpin')}
        </Button>
      </div>
      {inputError ? <FieldError id={inputErrorId} message={inputError} /> : null}
      {atLimit && field.max_items !== null ? (
        <p className="field__help set-help" id={limitId}>
          {/* translators: %d: how many entries the list can hold. */}
          {sprintf(__('You can add up to %d.', 'minpin'), field.max_items)}
        </p>
      ) : null}
    </FieldShell>
  );
}
