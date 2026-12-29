// A long choice list with search (currency, time zone) on the shared Combobox.
import * as React from 'react';
import { __ } from '@wordpress/i18n';
import type { SettingOption } from '@core/schemas/settings.schema';
import { Combobox, type ComboboxItem } from '@web/components/ui/Combobox';
import { FieldShell, fieldIds, describedByOf } from './FieldShell';
import { asText, type SearchSelectProps, type SettingsFieldProps } from './types';

const MAX_RESULTS = 200;

function defaultRender(option: SettingOption): React.ReactNode {
  const aside = option.description ?? option.group;
  return (
    <span className="set-opt">
      <span>{option.label}</span>
      {aside ? <small>{aside}</small> : null}
    </span>
  );
}

export function SearchSelectField({
  field,
  value,
  onChange,
  error,
  changed,
  idPrefix,
  hideReadOnlyNote,
  readOnlyId,
  selectedLabel,
  renderItem = defaultRender,
  full = false,
}: SettingsFieldProps & SearchSelectProps) {
  const ids = fieldIds(idPrefix, field.key);
  const text = asText(value);

  const byValue = React.useMemo(() => new Map(field.options.map((o) => [o.value, o])), [field.options]);
  const items = React.useMemo<ComboboxItem[]>(
    () => field.options.map((o) => ({ id: o.value, label: o.label })),
    [field.options],
  );
  const filter = React.useCallback(
    (q: string, list: ComboboxItem[]) => {
      const needle = q.trim().toLowerCase();
      if (needle === '') return list;
      return list.filter((item) => {
        const o = byValue.get(item.id);
        return [o?.label, o?.value, o?.description, o?.group].some((s) => s && s.toLowerCase().includes(needle));
      });
    },
    [byValue],
  );

  const current = byValue.get(text);
  return (
    <FieldShell field={field} ids={ids} changed={changed} error={error} hideReadOnlyNote={hideReadOnlyNote} full={full}>
      <Combobox
        id={ids.control}
        items={items}
        ariaLabel={field.label}
        placeholder={field.placeholder ?? undefined}
        emptyText={__('No matches', 'minpin')}
        filter={filter}
        selectedLabel={selectedLabel ?? current?.label ?? text}
        maxResults={MAX_RESULTS}
        pinnedId={text}
        disabled={field.read_only}
        invalid={Boolean(error)}
        describedBy={describedByOf(ids, field, error, { hideReadOnlyNote, readOnlyId })}
        renderItem={(item) => {
          const o = byValue.get(item.id);
          return o ? renderItem(o) : item.label;
        }}
        onSelect={(item) => onChange(item.id)}
      />
    </FieldShell>
  );
}
