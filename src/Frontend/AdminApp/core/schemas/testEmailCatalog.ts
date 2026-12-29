// GET /emails/catalog as the server sends it (labels and texts of EmailCatalog
// and PlaceholderCatalog; two of the four ready styles). Used by tests only.
import type { EmailCatalog, EmailCatalogItem } from './emails.schema';
import type { SettingsValues } from './settings.schema';

const COMMON = [
  'customer_name', 'customer_email', 'customer_phone', 'customer_notes', 'booking_id', 'booking_date',
  'booking_total_price', 'booking_already_paid', 'booking_left_to_pay', 'booking_coupon_code',
  'booking_coupon_discount', 'reservations_details', 'site_title', 'site_link',
];
const ALL: EmailCatalogItem['modes'] = ['auto', 'manual', 'payment'];

function email(
  key: string,
  label: string,
  modes: EmailCatalogItem['modes'],
  when: Record<string, string>,
  extra: string[],
  requires: string | null = null,
): EmailCatalogItem {
  const audience = key.startsWith('admin_') ? 'admin' : key.startsWith('employee_') ? 'employee' : 'customer';
  const timed = key.startsWith('customer_reminder') ? 'before' : key === 'customer_follow_up' ? 'after' : null;
  return {
    key,
    audience,
    label,
    modes,
    when,
    requires,
    button: audience === 'customer' && !['customer_cancelled_booking', 'customer_follow_up', 'customer_account_creation'].includes(key),
    timed,
    channel: 'email',
    custom: null,
    placeholders: key === 'customer_account_creation' || audience === 'employee' ? extra : [...COMMON, ...extra],
  };
}

const tag = (name: string, label: string, group: string, sample: string, block = false) => ({ tag: name, label, group, block, sample });

/** EmailDesignPresets::values('classic'). */
const CLASSIC: SettingsValues = {
  design_style: 'classic',
  design_font: 'helvetica',
  design_heading_font: 'same',
  design_card_radius: 3,
  design_logo_hidden: false,
  design_logo_link: true,
  design_logo_width: 160,
  design_logo_align: 'center',
  design_logo_placement: 'page',
  design_heading_hidden: false,
  design_heading_style: 'band',
  design_heading_align: 'left',
  design_heading_size: 'l',
  design_heading_padding: 'm',
  design_text_link_color: '#557da1',
  design_text_size: 14,
  design_text_line_height: 'relaxed',
  design_details_layout: 'card',
  design_details_tint: true,
  design_details_rows: ['service', 'when', 'employee', 'location', 'price'],
  design_button_hidden: false,
  design_button_style: 'filled',
  design_button_width: 'auto',
  design_button_align: 'left',
  design_button_color: '#557da1',
  design_button_radius: 3,
  design_divider_hidden: true,
  design_divider_color: '#e4e4e4',
  design_divider_thickness: 1,
  design_divider_space: 'm',
  design_footer_hidden: false,
  design_footer_color: '#8a8a8a',
  design_footer_align: 'center',
  design_footer_placement: 'page',
  email_base_color: '#557da1',
  email_bg_color: '#f5f5f5',
  email_body_bg_color: '#fdfdfd',
  email_text_color: '#505050',
};

export const TEST_CATALOG: EmailCatalog = {
  confirmation_mode: 'auto',
  online_cancel: true,
  account_creation: 'create_automatically',
  multilingual: false,
  site: { title: 'Clara Wellness Studio', link: 'clara.test' },
  logo: { id: 0, url: '', source: 'none' },
  footer: { default: '{site_title} · {site_link}' },
  emails: [
    email('customer_new_booking', 'Booking confirmed', ['auto', 'payment'], { auto: 'Right after a customer books on your site.', payment: 'When a customer books something with nothing to pay on your site.' }, ['cancelation_details']),
    email('customer_pending_booking', 'Booking received', ['manual'], { manual: 'Right after a customer books. Tells them you’ll confirm soon.' }, ['cancelation_details']),
    email('customer_approved_booking', 'Booking approved', ALL, {
      auto: 'When you confirm a booking you added in the admin.',
      manual: 'When you confirm a booking request.',
      payment: 'When you confirm a booking yourself, before it is paid.',
    }, ['cancelation_details']),
    email('customer_approved_payment', 'Payment received', ['payment'], { payment: 'When the customer pays for a booking made on your site.' }, ['cancelation_details', 'booking_payments']),
    email('customer_cancelled_booking', 'Booking cancelled', ALL, { all: 'When a booking is cancelled — by you or with the customer’s cancel link.' }, []),
    email('customer_reminder', 'Reminder', ALL, { all: 'Before a confirmed visit, at the time you choose.' }, ['cancelation_details', 'reservation_date', 'service_name']),
    email('customer_follow_up', 'After the visit', ALL, { all: 'Once after the last visit of a booking, at the time you choose. For example, to ask for a review.' }, ['reservation_date', 'service_name']),
    email('customer_account_creation', 'Account created', ALL, { all: 'When a booking on your site creates an account for the customer.' }, [
      'customer_name', 'customer_email', 'customer_phone', 'customer_account_setup_link', 'customer_account_link', 'site_title', 'site_link',
    ], 'account_creation'),
    email('employee_new_booking', 'New visit', ALL, { all: 'When an employee gets a visit: a new booking or one moved to them. Each employee hears only of their own visits.' }, [
      'customer_name', 'booking_id', 'booking_status', 'reservations_details', 'booking_edit_link', 'site_title', 'site_link', 'reservation_date', 'service_name',
    ]),
    email('admin_new_booking', 'New booking', ['auto', 'payment'], { auto: 'When a customer books and the booking is confirmed right away.', payment: 'When a customer books something with nothing to pay on your site.' }, ['booking_edit_link']),
    email('admin_pending_booking', 'New booking to confirm', ['manual'], { manual: 'When a customer asks for a booking you need to confirm.' }, ['booking_edit_link']),
    email('admin_approved_booking', 'Booking paid', ['payment'], { payment: 'When a customer books and pays on your site.' }, ['booking_payments', 'booking_edit_link']),
    email('admin_cancelled_booking', 'Booking cancelled by the customer', ALL, { all: 'When a customer cancels with the link in their email.' }, ['booking_payments', 'booking_edit_link'], 'online_cancel'),
  ],
  events: [
    { id: 'booked', label: 'When somebody books or you add a booking' },
    { id: 'before', label: 'Before a visit' },
  ],
  channels: [{ id: 'email', label: 'Email', audiences: ['customer', 'employee', 'admin', 'address'] }],
  placeholders: [
    tag('customer_name', 'Customer name', 'customer', 'Alex Sample'),
    tag('customer_email', 'Customer email', 'customer', 'alex.sample@example.com'),
    tag('customer_phone', 'Customer phone', 'customer', '+1 212 555 0100'),
    tag('customer_notes', 'Notes from the booking form', 'customer', 'First visit.'),
    tag('booking_id', 'Booking number', 'booking', '1001'),
    tag('booking_date', 'Date the booking was made', 'booking', 'December 25, 2026'),
    tag('booking_total_price', 'Total price', 'booking', '$90.00'),
    tag('booking_already_paid', 'Already paid', 'booking', '$90.00'),
    tag('booking_left_to_pay', 'Left to pay', 'booking', '$0.00'),
    tag('booking_coupon_code', 'Coupon code', 'booking', ''),
    tag('booking_coupon_discount', 'Coupon discount', 'booking', '$0.00'),
    tag('reservations_details', 'Booking details card', 'blocks', 'Therapy Session, May 1', true),
    tag('cancelation_details', 'Cancel link (text)', 'blocks', 'Cancel your booking', true),
    tag('booking_payments', 'Payment details', 'blocks', 'Payment method: PayPal', true),
    tag('booking_edit_link', 'Link to the booking in the admin', 'blocks', 'Open booking #1001', true),
    tag('site_title', 'Site name', 'site', 'Clara Wellness Studio'),
    tag('site_link', 'Link to your site', 'site', 'clara.test', true),
    tag('reservation_date', 'Date of the visit', 'visit', 'January 5, 2027'),
    tag('service_name', 'Service', 'visit', 'Therapy Session'),
    tag('booking_status', 'Status of the booking', 'booking', 'Confirmed'),
    tag('customer_account_setup_link', 'Link to choose a password', 'account', 'Choose your password'),
    tag('customer_account_link', 'Link to the account page', 'account', 'https://clara.test/my-account'),
  ],
  presets: {
    classic: { label: 'Classic', description: 'A color band on top, as in the first MinPin emails.', values: CLASSIC },
    calm: {
      label: 'Calm',
      description: 'Quiet and clear. Suits clinics.',
      values: {
        ...CLASSIC,
        design_style: 'calm',
        design_card_radius: 12,
        design_logo_align: 'left',
        design_logo_placement: 'card',
        design_heading_style: 'line',
        design_heading_size: 'm',
        design_text_link_color: '#3858e9',
        design_text_size: 15,
        design_button_color: '#3858e9',
        design_button_radius: 8,
        design_divider_color: '#e2e9f6',
        design_footer_color: '#667a6d',
        email_base_color: '#3858e9',
        email_bg_color: '#edf2fa',
        email_body_bg_color: '#ffffff',
        email_text_color: '#2b3a30',
      },
    },
  },
  fonts: [{ value: 'helvetica', label: 'Helvetica / Arial' }],
};
