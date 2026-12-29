// The Customer emails group as EmailsSettingsHandler describes it, with its
// values — the fixture of the Customer emails tests. Used by tests only.
import type { SettingField, SettingsGroupSchema, SettingsIndex, SettingsValues } from '@core/schemas/settings.schema';
import { TEST_CATALOG } from '@core/schemas/testEmailCatalog';
import { makeField } from './testField';
import { TEST_GROUPS, TEST_VALUES } from './testScreen';

export const STANDARD = {
  subject: '{site_title} - Booking #{booking_id}',
  heading: 'Booking #{booking_id}',
  text: 'Dear {customer_name},\n\nYour appointment has been booked.\n\n{reservations_details}\n\nSee you soon.',
};
const FOOTER = TEST_CATALOG.footer.default;

type FieldSpec = Parameters<typeof makeField>[0];
const options = (labels: Record<string, string>) =>
  Object.entries(labels).map(([value, label]) => ({ value, label, description: null, group: null }));
const select = (key: string, label: string, labels: Record<string, string>): FieldSpec => ({ key, label, type: 'select', options: options(labels) });
const color = (key: string, label: string): FieldSpec => ({ key, label, type: 'color' });
const toggle = (key: string, label = 'Hide'): FieldSpec => ({ key, label, type: 'toggle' });
const px = (key: string, label: string, min: number, max: number): FieldSpec => ({ key, label, type: 'number', min, max, unit: 'px' });
const ALIGN = { left: 'Left', center: 'Center', right: 'Right' };
const SIZE = { s: 'S', m: 'M', l: 'L' };
const FONTS = { helvetica: 'Helvetica / Arial', georgia: 'Georgia (serif)' };

/** EmailsSettingsHandler::designSections(). */
const DESIGN_SECTIONS: [string, string, FieldSpec[]][] = [
  ['design_style', 'Style', [
    select('design_style', 'Style', { classic: 'Classic', calm: 'Calm', blush: 'Blush', studio: 'Studio' }),
    { key: 'design_order', type: 'list', label: 'Block order' },
  ]],
  ['design_page', 'Page and fonts', [
    select('design_font', 'Text', FONTS),
    select('design_heading_font', 'Headings', { same: 'Same as text', ...FONTS }),
    px('design_card_radius', 'Corner rounding', 0, 24),
    select('design_dark_mode', 'When the reader uses dark mode', { adapt: 'Let the app adapt', keep: 'Keep my colors' }),
  ]],
  ['design_logo', 'Logo', [
    toggle('design_logo_hidden'),
    { key: 'design_logo_id', type: 'number', label: 'Logo', min: 0, max: 2147483647 },
    px('design_logo_width', 'Width', 60, 280),
    select('design_logo_align', 'Alignment', ALIGN),
    select('design_logo_placement', 'Place', { page: 'Above the email', card: 'Inside the email' }),
    toggle('design_logo_link', 'Link to your site'),
  ]],
  ['design_heading', 'Heading', [
    toggle('design_heading_hidden'),
    select('design_heading_style', 'Look', { band: 'Color band', line: 'Accent line', plain: 'Plain' }),
    select('design_heading_align', 'Alignment', ALIGN),
    select('design_heading_size', 'Text size', SIZE),
    select('design_heading_padding', 'Space', SIZE),
  ]],
  ['design_text', 'Email text', [
    color('design_text_link_color', 'Link color'),
    px('design_text_size', 'Text size', 14, 16),
    select('design_text_line_height', 'Line spacing', { normal: 'Tight', relaxed: 'Airy' }),
  ]],
  ['design_details', 'Booking details', [
    select('design_details_layout', 'Look', { card: 'Card', list: 'One line per service' }),
    toggle('design_details_tint', 'Tinted card with an accent edge'),
    { key: 'design_details_rows', type: 'list', label: 'Rows' },
  ]],
  ['design_button', 'Button', [
    toggle('design_button_hidden'),
    { key: 'design_button_label', type: 'text', label: 'Words', required: true, max_length: 40 },
    select('design_button_style', 'Look', { filled: 'Filled', outline: 'Outline' }),
    select('design_button_width', 'Width', { auto: 'Fit', full: 'Full' }),
    select('design_button_align', 'Alignment', ALIGN),
    color('design_button_color', 'Color'),
    px('design_button_radius', 'Corner rounding', 0, 24),
  ]],
  ['design_divider', 'Divider', [
    toggle('design_divider_hidden'),
    color('design_divider_color', 'Line color'),
    px('design_divider_thickness', 'Thickness', 1, 4),
    select('design_divider_space', 'Space', SIZE),
  ]],
  ['design_footer', 'Footer', [
    toggle('design_footer_hidden'),
    color('design_footer_color', 'Text color'),
    select('design_footer_align', 'Alignment', ALIGN),
    select('design_footer_placement', 'Place', { page: 'Below the email', card: 'Inside the email' }),
  ]],
];

/** A site that saved the Classic style. */
const DESIGN_VALUES: SettingsValues = {
  ...TEST_CATALOG.presets.classic.values,
  design_order: ['logo', 'header', 'content', 'button', 'divider', 'footer'],
  design_dark_mode: 'adapt',
  design_logo_id: 0,
  design_button_label: 'Cancel booking',
};

const EMAIL_KEYS = TEST_CATALOG.emails.map((e) => e.key);

export interface EmailsFixtureOptions {
  /** The addresses are read-only (a manager, not an administrator). */
  addressesReadOnly?: boolean;
  /** Overrides by field key. */
  fields?: Record<string, Partial<SettingField>>;
}

export function emailsGroup({ addressesReadOnly = false, fields = {} }: EmailsFixtureOptions = {}): SettingsGroupSchema {
  const field = (f: Parameters<typeof makeField>[0]) => makeField({ ...f, ...fields[f.key] });
  const section = (id: string, label: string, list: SettingField[]) => ({ id, label, description: null, fields: list });
  const address = { read_only: addressesReadOnly };
  return {
    id: 'emails',
    label: 'Customer emails',
    description: 'Who the emails come from, how they look, and which ones go out.',
    developer: false,
    sections: [
      section('sender', 'Sender', [
        field({ key: 'admin_email', type: 'email', label: 'Your email for booking notifications', fallback: 'wp-admin@example.test', ...address }),
        field({ key: 'from_email', type: 'email', label: 'From email', fallback: 'wp-admin@example.test', ...address }),
        field({ key: 'from_name', type: 'text', label: 'From name', fallback: 'Clara Wellness Studio', max_length: 100 }),
      ]),
      section('look', 'Look', [
        field({ key: 'email_logo_url', type: 'url', label: 'Logo URL' }),
        field({ key: 'email_footer_text', type: 'textarea', label: 'Footer text', default: FOOTER, max_length: 2000 }),
        field({ key: 'email_base_color', type: 'color', label: 'Accent color', default: '#557da1' }),
        field({ key: 'email_bg_color', type: 'color', label: 'Page background', default: '#f5f5f5' }),
        field({ key: 'email_body_bg_color', type: 'color', label: 'Email background', default: '#fdfdfd' }),
        field({ key: 'email_text_color', type: 'color', label: 'Text color', default: '#505050' }),
      ]),
      ...TEST_CATALOG.emails.map((email) =>
        section(email.key, email.label, [
          field({ key: email.key, type: 'toggle', label: email.label, default: true }),
          ...(email.timed
            ? [
                field({ key: `${email.key}_lead_hours`, type: 'number', label: 'Send before the visit', help: '24 hours is the same time the day before.', min: 1, max: 720, unit: 'hours', default: 24 }),
                field({ key: `${email.key}_send_at`, type: 'select', label: 'Time of day', default: '', options: [{ value: '', label: 'The time the visit starts', group: null, description: null }, { value: '18:00', label: '6:00 pm', group: null, description: null }] }),
              ]
            : []),
          field({ key: `${email.key}_subject`, type: 'text', label: 'Subject', help: 'The inbox line.', max_length: 200, fallback: STANDARD.subject }),
          field({ key: `${email.key}_heading`, type: 'text', label: 'Heading', help: 'The large title.', max_length: 200, fallback: STANDARD.heading }),
          field({ key: `${email.key}_text`, type: 'textarea', label: 'Text', max_length: 5000, fallback: STANDARD.text }),
          ...(email.key !== 'customer_account_creation'
            ? [field({ key: `${email.key}_recipients`, type: 'list', label: 'Also send to', item_label: 'email address', max_items: 10, default: [], ...address })]
            : []),
        ]),
      ),
      ...DESIGN_SECTIONS.map(([id, label, list]) => section(id, label, list.map((f) => field({ default: DESIGN_VALUES[f.key], ...f })))),
    ],
  };
}

export function emailsIndex(options: EmailsFixtureOptions = {}): SettingsIndex {
  const schema = TEST_GROUPS.map((g) => (g.id === 'emails' ? emailsGroup(options) : g));
  return { groups: schema.map((g) => g.id), schema };
}

export function emailsValues(emails: SettingsValues = {}): Record<string, SettingsValues> {
  const all = JSON.parse(JSON.stringify(TEST_VALUES)) as Record<string, SettingsValues>;
  all.emails = {
    admin_email: '',
    from_email: '',
    from_name: '',
    email_logo_url: '',
    email_footer_text: FOOTER,
    ...DESIGN_VALUES,
    ...Object.fromEntries(
      EMAIL_KEYS.flatMap((key) => [
        [key, true],
        [`${key}_subject`, ''],
        [`${key}_heading`, ''],
        [`${key}_text`, ''],
        ...(key !== 'customer_account_creation' ? [[`${key}_recipients`, []]] : []),
      ]),
    ),
    customer_reminder: false,
    customer_reminder_lead_hours: 24,
    customer_reminder_send_at: '',
    customer_follow_up: false,
    customer_follow_up_lead_hours: 24,
    customer_follow_up_send_at: '',
    ...emails,
  };
  return all;
}
