// Which settings make up the email design, and where each one is changed: in
// the panel of a block or on the Style tab. The values of the ready styles come
// from the server (EmailDesignPresets).
import type { EmailCatalog } from '@core/schemas/emails.schema';
import type { SettingField, SettingValue, SettingsValues } from '@core/schemas/settings.schema';
import { valuesEqual } from '../../../lib/draft';
import { EMAIL_BLOCKS, type EmailBlock } from '../../../routeParams';

export const DESIGN_ORDER = 'design_order';

export const BLOCK_KEYS: Record<EmailBlock, string[]> = {
  logo: [
    'design_logo_hidden', 'design_logo_id', 'email_logo_url', 'design_logo_width', 'design_logo_align',
    'design_logo_placement', 'design_logo_link',
  ],
  header: [
    'design_heading_hidden', 'design_heading_style', 'email_base_color', 'design_heading_align',
    'design_heading_size', 'design_heading_padding',
  ],
  content: ['email_text_color', 'design_text_link_color', 'design_text_size', 'design_text_line_height', 'email_body_bg_color'],
  details: ['design_details_layout', 'design_details_rows', 'design_details_tint'],
  button: [
    'design_button_hidden', 'design_button_label', 'design_button_style', 'design_button_color',
    'design_button_radius', 'design_button_width', 'design_button_align',
  ],
  divider: ['design_divider_hidden', 'design_divider_color', 'design_divider_thickness', 'design_divider_space'],
  footer: ['design_footer_hidden', 'email_footer_text', 'design_footer_color', 'design_footer_align', 'design_footer_placement'],
};

export const STYLE_KEYS = [
  'design_style', 'email_bg_color', 'email_body_bg_color', 'design_card_radius', 'design_font',
  'design_heading_font', 'design_dark_mode',
];

/** The setting that hides a block. The text and the booking details in it are always there. */
export const HIDDEN_KEYS: Partial<Record<EmailBlock, string>> = {
  logo: 'design_logo_hidden',
  header: 'design_heading_hidden',
  button: 'design_button_hidden',
  divider: 'design_divider_hidden',
  footer: 'design_footer_hidden',
};

/** Older settings that are a part of the design too. */
const LOOK_KEYS = ['email_logo_url', 'email_footer_text', 'email_base_color', 'email_bg_color', 'email_body_bg_color', 'email_text_color'];

export const isDesignKey = (key: string): boolean => key.startsWith('design_') || LOOK_KEYS.includes(key);

export interface DesignPlace {
  block?: EmailBlock;
  panel?: 'style';
}

/** Where a setting is changed ({} is the list of blocks), or null: not in the design. */
export function placeOfKey(key: string): DesignPlace | null {
  if (!isDesignKey(key)) return null;
  const block = EMAIL_BLOCKS.find((id) => BLOCK_KEYS[id].includes(key));
  if (block) return { block };
  return STYLE_KEYS.includes(key) ? { panel: 'style' } : {};
}

const HEX = /^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/i;

function fullHex(color: string): string {
  const hex = color.toLowerCase();
  return hex.length === 4 ? `#${[...hex.slice(1)].map((digit) => digit + digit).join('')}` : hex;
}

/** Equal, or the same color written another way. */
export function sameLook(a: SettingValue | undefined, b: SettingValue | undefined): boolean {
  if (typeof a === 'string' && typeof b === 'string' && HEX.test(a) && HEX.test(b)) return fullHex(a) === fullHex(b);
  return valuesEqual(a, b);
}

/** The style of a site that has not chosen one (EmailDesignPresets::STANDARD). */
const STANDARD = 'calm';

export type EmailPreset = EmailCatalog['presets'][string];

export function presetOf(draft: SettingsValues, catalog: EmailCatalog): EmailPreset {
  return catalog.presets[String(draft.design_style)] ?? catalog.presets[STANDARD];
}

/** The chosen style no longer looks as it came. */
export function presetEdited(draft: SettingsValues, catalog: EmailCatalog): boolean {
  return Object.entries(presetOf(draft, catalog).values).some(([key, value]) => !sameLook(draft[key], value));
}

/** The values the style gives a block: its look, not whether it shows. */
export function blockPresetValues(block: EmailBlock, draft: SettingsValues, catalog: EmailCatalog): SettingsValues {
  const { values } = presetOf(draft, catalog);
  return Object.fromEntries(
    BLOCK_KEYS[block].filter((key) => key in values && key !== HIDDEN_KEYS[block]).map((key) => [key, values[key]]),
  );
}

export function blockLookDiffers(block: EmailBlock, draft: SettingsValues, catalog: EmailCatalog): boolean {
  return Object.entries(blockPresetValues(block, draft, catalog)).some(([key, value]) => !sameLook(draft[key], value));
}

/** The order with a block at another place, or the same array when it cannot go there. */
export function movedBlock(order: string[], block: string, to: number): string[] {
  const from = order.indexOf(block);
  if (from < 0 || to < 0 || to >= order.length || to === from) return order;
  const next = order.filter((id) => id !== block);
  next.splice(to, 0, block);
  return next;
}

/** "Reset to default": the standard look. The logo picture stays. */
export function resetValues(fields: Record<string, SettingField>, draft: SettingsValues, catalog: EmailCatalog): SettingsValues {
  const out: SettingsValues = {};
  for (const field of Object.values(fields)) {
    if (!field.key.startsWith('design_') || field.key === 'design_logo_id') continue;
    out[field.key] = field.default as SettingValue;
  }
  Object.assign(out, catalog.presets[STANDARD].values);
  if (draft.email_footer_text !== catalog.footer.default) {
    out.email_footer_text = catalog.footer.default;
  }
  return out;
}
