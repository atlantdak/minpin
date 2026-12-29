import type { SettingField, SettingsGroupSchema } from '@core/schemas/settings.schema';

/** A full field descriptor (every key the REST contract sends) with overrides. */
export function makeField(overrides: Partial<SettingField> & Pick<SettingField, 'key' | 'type'>): SettingField {
  return {
    label: overrides.key,
    help: null,
    default: '',
    options: [],
    searchable: false,
    allow_custom: false,
    min: null,
    max: null,
    step: null,
    unit: null,
    max_length: null,
    required: false,
    max_items: null,
    item_label: null,
    placeholder: null,
    fallback: null,
    warning: null,
    change_warning: null,
    scope: 'plugin',
    read_only: false,
    ...overrides,
  };
}

export function makeGroup(id: string, fields: SettingField[]): SettingsGroupSchema {
  return {
    id,
    label: id,
    description: null,
    developer: false,
    sections: [{ id: 'main', label: 'Main', description: null, fields }],
  };
}
