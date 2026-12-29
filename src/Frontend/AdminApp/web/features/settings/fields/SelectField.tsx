// Choice from a list. Options with a `group` go into <optgroup>s. With
// allow_custom the last option is "Custom…": it opens a field for an own value
// (a date format, say) without changing the value until the owner types.
import * as React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import type { SettingOption } from '@core/schemas/settings.schema';
import { FieldShell, fieldIds, controlAria } from './FieldShell';
import { asText, type CustomOpenProps, type SettingsFieldProps } from './types';

export const CUSTOM_OPTION = '__custom__';

type Block = { group: null; option: SettingOption } | { group: string; options: SettingOption[] };

/** Keeps the order of the list; a group is drawn where its first option stands. */
function blocksOf(options: SettingOption[]): Block[] {
  const blocks: Block[] = [];
  const byGroup = new Map<string, SettingOption[]>();
  for (const option of options) {
    if (option.group === null || option.group === '') {
      blocks.push({ group: null, option });
      continue;
    }
    const list = byGroup.get(option.group);
    if (list) {
      list.push(option);
    } else {
      const fresh = [option];
      byGroup.set(option.group, fresh);
      blocks.push({ group: option.group, options: fresh });
    }
  }
  return blocks;
}

export function SelectField({
  field,
  value,
  onChange,
  onBlur,
  error,
  changed,
  idPrefix,
  hideReadOnlyNote,
  readOnlyId,
  customOpen: customOpenProp,
  onCustomOpenChange,
}: SettingsFieldProps & CustomOpenProps) {
  const ids = fieldIds(idPrefix, field.key);
  const text = asText(value);
  const [customOpenInner, setCustomOpenInner] = React.useState(false);
  const customOpen = customOpenProp ?? customOpenInner;
  const setCustomOpen = (open: boolean) => {
    if (customOpenProp === undefined) setCustomOpenInner(open);
    onCustomOpenChange?.(open);
  };

  const listed = field.options.some((o) => o.value === text);
  const isCustom = field.allow_custom && (customOpen || !listed);
  const customRef = React.useRef<HTMLInputElement>(null);
  const focusCustom = React.useRef(false);

  React.useEffect(() => {
    if (isCustom && focusCustom.current) {
      focusCustom.current = false;
      customRef.current?.focus();
    }
  }, [isCustom]);

  const customId = `${ids.control}-custom`;

  return (
    <FieldShell field={field} ids={ids} changed={changed} error={error} hideReadOnlyNote={hideReadOnlyNote}>
      <select
        id={ids.control}
        className={error && !isCustom ? 'bk-select bk-input--error' : 'bk-select'}
        value={isCustom ? CUSTOM_OPTION : text}
        disabled={field.read_only}
        {...controlAria(ids, field, isCustom ? null : error, { hideReadOnlyNote, readOnlyId })}
        onChange={(e) => {
          const next = (e.target as HTMLSelectElement).value;
          if (next === CUSTOM_OPTION) {
            focusCustom.current = true;
            setCustomOpen(true);
            return;
          }
          if (customOpen) setCustomOpen(false);
          onChange(next);
        }}
        onBlur={onBlur}
      >
        {blocksOf(field.options).map((block) =>
          block.group === null ? (
            <option key={`o:${block.option.value}`} value={block.option.value}>
              {block.option.label}
            </option>
          ) : (
            <optgroup key={`g:${block.group}`} label={block.group}>
              {block.options.map((o) => (
                <option key={o.value} value={o.value}>
                  {o.label}
                </option>
              ))}
            </optgroup>
          ),
        )}
        {field.allow_custom ? <option value={CUSTOM_OPTION}>{__('Custom…', 'minpin')}</option> : null}
      </select>
      {isCustom ? (
        <input
          ref={customRef}
          id={customId}
          type="text"
          className={error ? 'bk-input bk-input--error mono' : 'bk-input mono'}
          value={text}
          spellCheck={false}
          autoComplete="off"
          disabled={field.read_only}
          /* translators: %s: the name of the setting, e.g. "Date format". */
          aria-label={sprintf(__('Your own value for %s', 'minpin'), field.label)}
          {...controlAria(ids, field, error, { hideReadOnlyNote, readOnlyId })}
          onChange={(e) => onChange((e.target as HTMLInputElement).value)}
          onBlur={onBlur}
        />
      ) : null}
    </FieldShell>
  );
}
