// What a list of records (a field of type "items") needs to know about its entries.
import { __, sprintf } from '@wordpress/i18n';
import type { AddonField } from '@core/types/boot-payload';
import { stringsOf, type SettingField, type SettingItem, type SettingItemForm } from '@core/schemas/settings.schema';
import { validateField } from '../lib/validateField';

let created = 0;

/** A new entry with the defaults of its fields. The server gives it a real id when the list is saved. */
export function newItem(form: SettingItemForm): SettingItem {
  created += 1;
  const defaults = form.fields.map((field) => [field.key, field.default as SettingItem[string]]);
  return { id: `new:${created}`, ...Object.fromEntries(defaults) };
}

export const isSaved = (item: SettingItem): boolean => !String(item.id).startsWith('new:');

export function shownFields(form: SettingItemForm, item: SettingItem): SettingField[] {
  return form.fields.filter((field) => {
    const when = form.shown_when[field.key];
    return !when || when.values.includes(String(item[when.key]));
  });
}

export function itemErrors(form: SettingItemForm, item: SettingItem): Record<string, string> {
  const found = shownFields(form, item).map((field) => [field.key, validateField(field, item[field.key])]);
  return Object.fromEntries(found.filter(([, error]) => error !== null));
}

/** Its name in the list: the first shown title that is filled in. */
export function itemTitle(form: SettingItemForm, item: SettingItem): string {
  const given = form.names?.[String(item.id)];
  if (given) return given;
  const shown = shownFields(form, item).map((field) => field.key);
  const key = form.title_keys.find((k) => shown.includes(k) && String(item[k] ?? '').trim() !== '');
  return key ? String(item[key]) : __('No name', 'minpin');
}

export function itemSummary(form: SettingItemForm, item: SettingItem): string {
  const parts = shownFields(form, item)
    .filter((field) => form.summary_keys.includes(field.key))
    .map((field) => {
      const value = item[field.key];
      if (field.type === 'toggle') return value === true ? field.label : '';
      if (field.type === 'checklist') {
        const names = field.options.filter((o) => stringsOf(value).includes(o.value)).map((o) => o.label);
        /* translators: 1: the name of a setting, 2: what is chosen in it. */
        return names.length > 0 ? sprintf(__('%1$s: %2$s', 'minpin'), field.label, names.join(', ')) : '';
      }
      return field.options.find((o) => o.value === value)?.label ?? String(value ?? '');
    });
  return parts.filter(Boolean).join(' · ');
}

/** The entry as a question of the booking form (ItemForm::PREVIEW_QUESTION); null while it has no text. */
export function asQuestion(form: SettingItemForm, item: SettingItem): AddonField | null {
  const shown = shownFields(form, item).map((field) => field.key);
  const text = (key: string) => (shown.includes(key) ? String(item[key] ?? '').trim() : '');
  const label = text('label') || text('text');
  if (label === '') return null;
  const types = shown.includes('file_types') ? form.fields.find((field) => field.key === 'file_types') : undefined;
  const options = [...new Set(text('options').split('\n').map((line) => line.trim()).filter(Boolean))];
  return {
    name: 'preview',
    type: String(item.type) as AddonField['type'],
    label,
    help: text('help'),
    placeholder: text('placeholder'),
    format: text('format'),
    required: shown.includes('required') && item.required === true,
    max_length: Number(item.max_length) || 200,
    options: options.map((option) => ({ value: option, label: option })),
    services: [],
    ...(types && {
      file: {
        types: types.options.filter((o) => stringsOf(item.file_types).includes(o.value)).map((o) => o.label),
        accept: '',
        max_size: (Number(item.max_size_mb) || 1) * 1024 * 1024,
        max_files: Number(item.max_files) || 1,
        upload: '',
      },
    }),
  };
}
