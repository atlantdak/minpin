// The Booking group's description as PR 3.0 sends it, with its values — the
// fixture of the Booking section tests. Used by tests only.
import type { SettingField, SettingsGroupSchema, SettingsIndex, SettingsValues } from '@core/schemas/settings.schema';
import { makeField } from './testField';
import { TEST_GROUPS, TEST_VALUES } from './testScreen';

export const opt = (value: string, label: string, description: string | null = null, group: string | null = null) => ({
  value,
  label,
  description,
  group,
});

function confirmationField(withPayment: boolean, paymentWorks: boolean): SettingField {
  return makeField({
    key: 'confirmation_mode',
    type: 'radio',
    label: 'Confirmation',
    help: 'Decides which emails go out when a booking is made and whether the booking form asks for payment.',
    options: [
      opt('auto', 'Confirm immediately', 'The customer gets a “Booking confirmed” email right after booking.'),
      opt('manual', 'I confirm manually', 'The customer gets a “Request received” email.'),
      ...(withPayment ? [opt('payment', 'Confirm after payment')] : []),
    ],
    warning: withPayment && !paymentWorks ? 'Online payment isn’t set up on your site, so no payment will ever confirm a booking.' : null,
  });
}

export interface BookingFixtureOptions {
  withPayment?: boolean;
  /** A payment service is set up: the "after payment" mode is a choice like the others. */
  paymentWorks?: boolean;
  /** The three site-wide fields are read-only (a manager, not an administrator). */
  siteReadOnly?: boolean;
}

export function bookingGroup({ withPayment = false, paymentWorks = false, siteReadOnly = false }: BookingFixtureOptions = {}): SettingsGroupSchema {
  const site = { scope: 'site' as const, read_only: siteReadOnly };
  return {
    id: 'booking',
    label: 'Booking',
    description: 'How bookings are confirmed, and how times and prices look.',
    developer: false,
    sections: [
      {
        id: 'confirmation',
        label: 'Confirming bookings',
        description: 'What happens after a customer books on your website.',
        fields: [confirmationField(withPayment, paymentWorks)],
      },
      {
        id: 'cancelling',
        label: 'Online cancelling',
        description: null,
        fields: [
          makeField({
            key: 'user_can_cancel_booking',
            type: 'toggle',
            label: 'Customers can cancel online',
            help: 'Standard emails to customers get a cancel link. Customers can cancel until the appointment starts.',
            default: false,
          }),
        ],
      },
      {
        id: 'accounts',
        label: 'Customer accounts',
        description: 'With an account, customers sign in on your site and see their bookings.',
        fields: [
          makeField({
            key: 'customer_account_creation_mode',
            type: 'radio',
            label: 'Create accounts for customers',
            default: 'account_creation_disabled',
            options: [
              opt('account_creation_disabled', 'Don’t create accounts'),
              opt('create_by_customer_request', 'When the customer asks for it'),
              opt('create_automatically', 'For every new customer', 'Every new customer gets an email about the account, even without asking for one.'),
            ],
          }),
          makeField({
            key: 'customer_account_page',
            type: 'select',
            label: 'Account page',
            searchable: true,
            default: '0',
            options: [opt('0', 'No page'), opt('7', 'My account', '/my-account')],
          }),
        ],
      },
      {
        id: 'slots',
        label: 'Time slots',
        description: 'How often customers see a free start time in the booking form.',
        fields: [
          makeField({
            key: 'default_time_step',
            type: 'number',
            label: 'Show a free time every',
            help: 'Services with their own step keep it.',
            min: 1,
            max: 720,
            unit: 'min',
            default: 30,
          }),
          makeField({
            key: 'time_step_alignment',
            type: 'radio',
            label: 'Start of each free period',
            options: [opt('none', 'Right away'), opt('hour', 'At the next full hour')],
          }),
        ],
      },
      {
        id: 'money',
        label: 'Prices',
        description: 'Used for service prices, the booking form, emails and this admin.',
        fields: [
          makeField({
            key: 'currency',
            type: 'select',
            label: 'Currency',
            searchable: true,
            options: [opt('USD', 'US Dollar', '$'), opt('EUR', 'Euro', '€')],
            change_warning: 'Service prices will show the new currency. Existing bookings keep the currency they were made in.',
          }),
          makeField({
            key: 'currency_position',
            type: 'select',
            label: 'Symbol position',
            options: [
              opt('before', 'Before the amount', '$99.99'),
              opt('after', 'After the amount', '99.99$'),
              opt('before_with_space', 'Before, with a space', '$ 99.99'),
              opt('after_with_space', 'After, with a space', '99.99 $'),
            ],
          }),
          makeField({
            key: 'decimal_separator',
            type: 'select',
            label: 'Decimal separator',
            options: [opt('.', 'Dot'), opt(',', 'Comma')],
          }),
          makeField({
            key: 'thousand_separator',
            type: 'select',
            label: 'Thousands separator',
            options: [opt(',', 'Comma'), opt('.', 'Dot'), opt(' ', 'Space'), opt("'", 'Apostrophe'), opt('', 'None')],
          }),
          makeField({ key: 'number_of_decimals', type: 'number', label: 'Digits after the decimal point', min: 0, max: 4, default: 2 }),
        ],
      },
      {
        id: 'site',
        label: 'Date and time',
        description: 'Booking times, opening hours and emails use these.',
        fields: [
          makeField({
            key: 'timezone',
            type: 'select',
            label: 'Time zone',
            searchable: true,
            default: 'UTC+0',
            options: [
              opt('America/New_York', 'America/New York', null, 'America'),
              opt('Europe/Berlin', 'Europe/Berlin', null, 'Europe'),
              opt('Europe/Kyiv', 'Europe/Kyiv', null, 'Europe'),
              opt('UTC+0', 'UTC+0', null, 'Manual offsets'),
              opt('UTC+3', 'UTC+3', null, 'Manual offsets'),
            ],
            change_warning: 'Working hours and free times are read in this time zone.',
            ...site,
          }),
          makeField({
            key: 'date_format',
            type: 'select',
            label: 'Date format',
            allow_custom: true,
            default: 'F j, Y',
            options: [opt('F j, Y', 'September 18, 2026', 'F j, Y'), opt('Y-m-d', '2026-09-18', 'Y-m-d')],
            ...site,
          }),
          makeField({
            key: 'time_format',
            type: 'select',
            label: 'Time format',
            allow_custom: true,
            default: 'g:i a',
            options: [opt('g:i a', '3:30 pm', 'g:i a'), opt('H:i', '15:30', 'H:i')],
            ...site,
          }),
        ],
      },
    ],
  };
}

export function bookingIndex(options: BookingFixtureOptions = {}): SettingsIndex {
  const groups = [bookingGroup(options), ...TEST_GROUPS.filter((g) => g.id !== 'booking')];
  return { groups: groups.map((g) => g.id), schema: groups };
}

export function bookingValues(booking: SettingsValues = {}): Record<string, SettingsValues> {
  const all = JSON.parse(JSON.stringify(TEST_VALUES)) as Record<string, SettingsValues>;
  all.booking = {
    confirmation_mode: 'auto',
    user_can_cancel_booking: false,
    customer_account_creation_mode: 'account_creation_disabled',
    customer_account_page: '0',
    default_time_step: 30,
    time_step_alignment: 'none',
    currency: 'USD',
    currency_position: 'before',
    decimal_separator: '.',
    thousand_separator: ',',
    number_of_decimals: 2,
    timezone: 'UTC+0',
    date_format: 'F j, Y',
    time_format: 'g:i a',
    ...booking,
  };
  return all;
}
