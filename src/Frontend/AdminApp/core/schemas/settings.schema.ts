// src/Frontend/AdminApp/core/schemas/settings.schema.ts
//
// Shapes of the /minpin/v1/settings REST contract (PR 3.0):
// - GET /settings        → { groups, schema: [group descriptors] }
// - GET /settings/{id}   → flat values { key: value }
// - PUT /settings/{id}   → the same flat values after the save
//
// Every field descriptor always carries the full key set (missing = null,
// flags = false), so the schema is strict about keys being present.
import { z } from 'zod';

export const SETTING_FIELD_TYPES = [
  'toggle', 'number', 'text', 'email', 'url', 'color', 'textarea', 'select', 'radio', 'list',
  'checklist', 'items', 'image',
] as const;

export const SettingOptionSchema = z.object({
  value: z.string(),
  label: z.string(),
  description: z.string().nullable(),
  group: z.string().nullable(),
});

const PlainFieldSchema = z.object({
  key: z.string(),
  type: z.enum(SETTING_FIELD_TYPES),
  label: z.string(),
  help: z.string().nullable(),
  default: z.unknown(),
  options: z.array(SettingOptionSchema),
  searchable: z.boolean(),
  allow_custom: z.boolean(),
  min: z.number().nullable(),
  max: z.number().nullable(),
  step: z.number().nullable(),
  unit: z.string().nullable(),
  max_length: z.number().nullable(),
  required: z.boolean(),
  max_items: z.number().nullable(),
  item_label: z.string().nullable(),
  placeholder: z.string().nullable(),
  fallback: z.string().nullable(),
  warning: z.string().nullable(),
  change_warning: z.string().nullable(),
  scope: z.enum(['plugin', 'site']),
  read_only: z.boolean(),
  /** A write-only key: its saved value reads as a mask. */
  secret: z.boolean().optional(),
  /** The server has no OpenSSL: the key is stored as plain text. */
  unprotected: z.boolean().optional(),
  /** The text of an SMS: values of the tags in the sample booking, to count the parts of the message. */
  sms_samples: z.record(z.string()).nullish(),
});

/** How one entry of a field of type "items" is edited (PHP: ItemForm). */
export const SettingItemFormSchema = z.object({
  fields: z.array(PlainFieldSchema),
  title_keys: z.array(z.string()),
  summary_keys: z.array(z.string()),
  /** The toggle that turns an entry on and off. */
  switch_key: z.string().nullable(),
  /** A field is asked only while another one has one of the values. */
  shown_when: z.record(z.object({ key: z.string(), values: z.array(z.string()) })),
  /** Names by id of entries that are given: none can be added or deleted. */
  names: z.record(z.string()).optional(),
  preview: z.enum(['question']).nullable().catch(null),
  texts: z.object({
    add: z.string(),
    empty_title: z.string(),
    empty_text: z.string(),
    remove: z.string(),
    id_help: z.string().nullable(),
  }),
});

export const SettingFieldSchema = PlainFieldSchema.extend({
  /** Only in a field of type "items". */
  item: SettingItemFormSchema.optional(),
});

/** Where a payment service sends its events, and which ones it must send. */
export const SettingWebhookSchema = z.object({ url: z.string(), events: z.array(z.string()) });

/** A button that shows a file made with the unsaved settings; `path` is a POST route of minpin/v1. */
export const SettingPreviewSchema = z.object({ label: z.string(), path: z.string() });

/** An account connected through OAuth. `button` is a POST route of minpin/v1 that answers with `url` to go to or a `message`. */
export const SettingConnectSchema = z.object({
  steps: z.array(z.object({ text: z.string(), url: z.string().startsWith('https://').nullable() })),
  /** The redirect address, to copy to the service. */
  address: z.string(),
  status: z.string(),
  tone: z.enum(['success', 'warning', 'error', 'neutral']).catch('neutral'),
  /** Null: this person may not connect it. */
  button: z.object({ label: z.string(), path: z.string(), confirm: z.string().nullable() }).nullable(),
});

/** A table of what happened: `path` is a GET route of minpin/v1 that answers with a page of rows. */
export const SettingLogSchema = z.object({
  path: z.string(),
  /** key of the cell => title, in the order of the table. */
  columns: z.record(z.string()),
  empty: z.string(),
});

const LogCellSchema = z.object({
  text: z.string(),
  /** Shown as a badge of this colour. */
  tone: z.enum(['success', 'warning', 'error', 'info', 'neutral']).optional().catch('neutral'),
  /** A quiet line under the text. */
  note: z.string().optional(),
  /** An address of another site, after the note. */
  link: z.object({ label: z.string(), url: z.string().startsWith('https://') }).optional(),
  /** The text leads to this booking. */
  booking_id: z.number().optional(),
  /** The text leads to this employee. */
  employee_id: z.number().optional(),
});
export const LogRowsSchema = z.array(
  z.object({ id: z.number() }).catchall(z.union([z.string().transform((text) => ({ text })), LogCellSchema]))
    .transform(({ id, ...cells }) => ({ id, cells: cells as Record<string, LogCell | undefined> })),
);

export const SettingSectionSchema = z.object({
  id: z.string(),
  label: z.string(),
  description: z.string().nullable(),
  fields: z.array(SettingFieldSchema),
  webhook: SettingWebhookSchema.nullish(),
  preview: SettingPreviewSchema.nullish(),
  /** A button that tries out what is saved: POST to a path inside minpin/v1, with a phone number typed next to it. */
  check: z.object({
    label: z.string(),
    path: z.string(),
    phone: z.object({ label: z.string(), help: z.string() }).nullish(),
  }).nullish(),
  connect: SettingConnectSchema.nullish(),
  log: SettingLogSchema.nullish(),
});

export const SettingsGroupSchemaSchema = z.object({
  id: z.string(),
  label: z.string(),
  description: z.string().nullable(),
  developer: z.boolean(),
  sections: z.array(SettingSectionSchema),
  /** About the whole group. */
  warning: z.string().nullish(),
});

export const SettingsIndexSchema = z.object({
  groups: z.array(z.string()),
  schema: z.array(SettingsGroupSchemaSchema).default([]),
});

const PlainValueSchema = z.union([z.boolean(), z.number(), z.string(), z.array(z.string())]);
/** An entry of a field of type "items": its `id` and the values of its fields. */
export const SettingItemSchema = z.record(PlainValueSchema);
/** A stored value: toggle → bool, number → int, image → id in the Media Library or 0, list and checklist → string[], items → entries, the rest → string. */
export const SettingValueSchema = z.union([PlainValueSchema, z.array(SettingItemSchema)]);
/** PHP writes the values of a section without fields as []. */
export const SettingsValuesSchema = z.preprocess(
  (v) => (Array.isArray(v) && v.length === 0 ? {} : v),
  z.record(SettingValueSchema),
);

export type SettingFieldType = (typeof SETTING_FIELD_TYPES)[number];
export type SettingOption = z.infer<typeof SettingOptionSchema>;
export type SettingField = z.infer<typeof SettingFieldSchema>;
export type SettingWebhook = z.infer<typeof SettingWebhookSchema>;
export type SettingConnect = z.infer<typeof SettingConnectSchema>;
export type SettingLog = z.infer<typeof SettingLogSchema>;
export type LogCell = z.infer<typeof LogCellSchema>;
export type LogRow = z.infer<typeof LogRowsSchema>[number];
export type SettingSection = z.infer<typeof SettingSectionSchema>;
export type SettingsGroupSchema = z.infer<typeof SettingsGroupSchemaSchema>;
export type SettingsIndex = z.infer<typeof SettingsIndexSchema>;
export type SettingItemForm = z.infer<typeof SettingItemFormSchema>;
export type SettingItem = z.infer<typeof SettingItemSchema>;
export type SettingValue = z.infer<typeof SettingValueSchema>;
export type SettingsValues = z.infer<typeof SettingsValuesSchema>;

/** All fields of a group by key (for labels, validation, option lookup). */
export function fieldsOf(group: SettingsGroupSchema): Record<string, SettingField> {
  const out: Record<string, SettingField> = {};
  for (const section of group.sections) {
    for (const field of section.fields) {
      out[field.key] = field;
    }
  }
  return out;
}

/** The value of a list of strings. */
export function stringsOf(value: SettingValue | undefined): string[] {
  return Array.isArray(value) ? value.filter((entry): entry is string => typeof entry === 'string') : [];
}

/** The entries of a field of type "items". */
export function itemsOf(value: SettingValue | undefined): SettingItem[] {
  return Array.isArray(value) ? value.filter((entry): entry is SettingItem => typeof entry === 'object') : [];
}
