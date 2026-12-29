// Short field names for the save bar and the "leave with unsaved changes"
// dialog ("Time slot step", not the full label). Built per call so the
// strings translate at render time, never at import.
import { __, sprintf } from '@wordpress/i18n';
import type { SettingField } from '@core/schemas/settings.schema';
import { blockTitle } from '../sections/emails/design/blocks';
import { placeOfKey } from '../sections/emails/design/designKeys';

function shortLabels(): Record<string, string> {
  return {
    confirmation_mode: __('Confirmation', 'minpin'),
    customer_account_creation_mode: __('Customer accounts', 'minpin'),
    default_time_step: __('Time slot step', 'minpin'),
    time_step_alignment: __('Slot start', 'minpin'),
    currency: __('Currency', 'minpin'),
    currency_position: __('Symbol position', 'minpin'),
    thousand_separator: __('Thousands separator', 'minpin'),
    decimal_separator: __('Decimal separator', 'minpin'),
    number_of_decimals: __('Decimals', 'minpin'),
    timezone: __('Time zone', 'minpin'),
    date_format: __('Date format', 'minpin'),
    time_format: __('Time format', 'minpin'),
    allow_coupons: __('Coupons in the form', 'minpin'),
    default_form_preset_id: __('Form layout', 'minpin'),
    design_font: __('Text font', 'minpin'),
    design_heading_font: __('Heading font', 'minpin'),
    trusted_proxies: __('Trusted proxies', 'minpin'),
  };
}

/** Texts of an email are named with it: "Booking confirmed: Subject"; so is a part of the design: "Button: Color". */
const EMAIL_PART = /^(.+)_(?:lead_hours|send_at|subject|heading|text|recipients)$/;

export function shortLabel(key: string, fields: Record<string, SettingField> = {}): string {
  const label = shortLabels()[key] ?? fields[key]?.label ?? key;
  const block = key.startsWith('design_') ? placeOfKey(key)?.block : undefined;
  const owner = block ? blockTitle(block) : fields[EMAIL_PART.exec(key)?.[1] ?? '']?.label;
  /* translators: 1: the name of an email or a part of the design, 2: its setting, e.g. "Subject". */
  return owner && owner !== label ? sprintf(__('%1$s: %2$s', 'minpin'), owner, label) : label;
}
