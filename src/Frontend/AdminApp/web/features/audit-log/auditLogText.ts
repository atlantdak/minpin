// What the audit log calls the records, actions and fields it stores by code.
import { __, sprintf, _x } from '@wordpress/i18n';
import type { AppRoutePatch } from '@core/routing/AppRoute';
import type { AuditChange, AuditLogItem } from '@core/schemas/auditLog.schema';

const RECORDS: Record<string, string> = {
  booking: __('Booking', 'minpin'),
  customer: __('Customer', 'minpin'),
  employee: __('Employee', 'minpin'),
  service: __('Service', 'minpin'),
  service_category: __('Service category', 'minpin'),
  location: __('Location', 'minpin'),
  schedule: __('Schedule', 'minpin'),
  coupon: __('Coupon', 'minpin'),
  payment: __('Payment', 'minpin'),
  refund: __('Refund', 'minpin'),
  settings: __('Settings', 'minpin'),
  form_preset: __('Form preset', 'minpin'),
  form_page: __('Page with the booking form', 'minpin'),
  user: __('User', 'minpin'),
  import: __('Move from another plugin', 'minpin'),
  setup: __('Set up with AI', 'minpin'),
  addon: __('Add-on', 'minpin'),
};

const ACTIONS: Record<string, string> = {
  created: __('Created', 'minpin'),
  updated: __('Updated', 'minpin'),
  trashed: __('Moved to trash', 'minpin'),
  deleted: __('Deleted', 'minpin'),
  voided: __('Voided', 'minpin'),
  cancelled: __('Cancelled', 'minpin'),
  exported: __('Exported', 'minpin'),
  imported: __('Moved', 'minpin'),
  set_up: __('Set up from a file', 'minpin'),
  reordered: __('Reordered', 'minpin'),
  erased: __('Personal data erased', 'minpin'),
  force_deleted: __('Deleted for good', 'minpin'),
  denied: __('Access denied', 'minpin'),
  refund_failed: __('Refund failed', 'minpin'),
  account_created: __('Account created', 'minpin'),
  customer_account_linked: __('Account linked', 'minpin'),
  customer_account_unlinked: __('Account unlinked', 'minpin'),
  employee_account_linked: __('Employee account linked', 'minpin'),
  employee_account_unlinked: __('Employee account unlinked', 'minpin'),
  google_calendar_connected: __('Google Calendar connected', 'minpin'),
  google_calendar_disconnected: __('Google Calendar disconnected', 'minpin'),
  google_calendar_busy_changed: __('Busy time from Google turned on or off', 'minpin'),
  payment_confirmed_booking: __('Confirmed by payment', 'minpin'),
  payment_hold_confirmed_booking: __('Confirmed by money on hold', 'minpin'),
  payment_hold_ending: __('Money on hold ends soon', 'minpin'),
  payment_hold_captured: __('Held money taken', 'minpin'),
  payment_hold_released: __('Held money released', 'minpin'),
  payment_promised: __('Will pay without the site', 'minpin'),
  payment_recorded: __('Payment recorded by hand', 'minpin'),
  payment_corrected: __('Payment record corrected', 'minpin'),
  payment_record_cancelled: __('Payment record cancelled', 'minpin'),
  payment_expired: __('Not paid in time', 'minpin'),
  payment_partial_on_hold: __('Partly paid, on hold', 'minpin'),
  payment_for_closed_booking: __('Payment for a closed booking', 'minpin'),
  payment_exceeds_total: __('Paid more than the total', 'minpin'),
  payment_refunded: __('Refunded', 'minpin'),
  payment_refunded_at_gateway: __('Refunded at the gateway', 'minpin'),
  payment_refund_failed: __('Refund failed at the gateway', 'minpin'),
  payment_mismatch: __('Payment does not match', 'minpin'),
  payment_voided_here_only: __('Voided on this site only', 'minpin'),
  public_booking_payment_degraded: __('Accepted without payment', 'minpin'),
  coupon_limit_exceeded: __('Coupon limit exceeded', 'minpin'),
  schedule_break_override: __('Booked during a break', 'minpin'),
  closure_added: __('Closed for everyone', 'minpin'),
  closure_changed: __('Closure changed', 'minpin'),
  closure_removed: __('Closure removed', 'minpin'),
  role_changed: __('Role changed', 'minpin'),
  role_removed: __('Role removed', 'minpin'),
  confirmation_resent: __('Confirmation sent again', 'minpin'),
  invited: __('Invited', 'minpin'),
  password_link_sent: __('Password link sent', 'minpin'),
  password_changed: __('Password changed', 'minpin'),
  email_change_requested: __('New email entered', 'minpin'),
  sessions_ended: __('Signed out everywhere', 'minpin'),
  license_activated: __('License activated', 'minpin'),
  switched_on: __('Switched on', 'minpin'),
  switched_off: __('Switched off', 'minpin'),
  log_entry: __('Note', 'minpin'),
};

const FIELDS: Record<string, string> = {
  wp_user_id: __('Account', 'minpin'),
  confirmation_mode: __('How bookings are confirmed', 'minpin'),
  role: __('Role', 'minpin'),
  first_name: __('First name', 'minpin'),
  last_name: __('Last name', 'minpin'),
  customer_name: __('Customer name', 'minpin'),
  customer_email: __('Customer email', 'minpin'),
  customer_phone: __('Customer phone', 'minpin'),
  customer_notes: __('Customer notes', 'minpin'),
  image_id: __('Image', 'minpin'),
  photo_id: __('Photo', 'minpin'),
  status: __('Status', 'minpin'),
  type: __('Type', 'minpin'),
  amount: __('Amount', 'minpin'),
  currency: __('Currency', 'minpin'),
  gateway: __('Payment method', 'minpin'),
  price: __('Price', 'minpin'),
  duration: __('Duration', 'minpin'),
  name: __('Name', 'minpin'),
  title: _x('Name', 'of a service, location or view', 'minpin'),
  code: __('Code', 'minpin'),
  description: __('Description', 'minpin'),
  notes: __('Notes', 'minpin'),
  email: __('Email', 'minpin'),
  phone: __('Phone', 'minpin'),
  address: __('Address', 'minpin'),
  category_id: __('Category', 'minpin'),
  employees: __('Employees', 'minpin'),
  services: __('Services', 'minpin'),
  subtotal: __('Subtotal', 'minpin'),
  discount: __('Discount', 'minpin'),
  tax: __('Tax', 'minpin'),
  total: __('Total', 'minpin'),
  usage_limit: __('Usage limit', 'minpin'),
  expiration_date: __('Expiration date', 'minpin'),
  monday: __('Monday', 'minpin'),
  tuesday: __('Tuesday', 'minpin'),
  wednesday: __('Wednesday', 'minpin'),
  thursday: __('Thursday', 'minpin'),
  friday: __('Friday', 'minpin'),
  saturday: __('Saturday', 'minpin'),
  sunday: __('Sunday', 'minpin'),
  exceptions: __('Days off and special hours', 'minpin'),
};

/** Values stored by code. */
const VALUES: Record<string, Record<string, string>> = {
  status: {
    draft: __('Draft', 'minpin'),
    published: __('Active', 'minpin'),
    inactive: __('Inactive', 'minpin'),
    trash: __('Trash', 'minpin'),
    pending: __('Pending', 'minpin'),
    processing: __('Processing', 'minpin'),
    'on-hold': __('On-hold', 'minpin'),
    confirmed: __('Confirmed', 'minpin'),
    completed: __('Completed', 'minpin'),
    'no-show': __('No-show', 'minpin'),
    cancelled: __('Cancelled', 'minpin'),
    failed: __('Failed', 'minpin'),
    refunded: __('Refunded', 'minpin'),
  },
  type: {
    fixed: __('Fixed amount', 'minpin'),
    percentage: __('Percentage', 'minpin'),
  },
  role: {
    minpin_appointment_manager: __('Manager', 'minpin'),
    minpin_appointment_employee: __('Employee', 'minpin'),
    minpin_appointment_receptionist: __('Receptionist', 'minpin'),
    minpin_appointment_branch_manager: __('Branch manager', 'minpin'),
    minpin_appointment_accountant: __('Accountant', 'minpin'),
  },
};

const SETTINGS_TABS: Record<string, string> = {
  booking: _x('Booking', 'a section of the settings', 'minpin'),
  emails: __('Notifications', 'minpin'),
  form: __('Booking form', 'minpin'),
  payments: __('Payments', 'minpin'),
  google_calendar: __('Google Calendar', 'minpin'),
  team: __('Team and access', 'minpin'),
  addons: __('Add-ons', 'minpin'),
  developer: __('Developer', 'minpin'),
};

/** "some_new_code" → "Some new code": an add-on's codes still read as words. */
function words(code: string): string {
  const text = code.replace(/[_-]+/g, ' ').trim();
  return text.charAt(0).toUpperCase() + text.slice(1);
}

export const recordName = (type: string): string => RECORDS[type] ?? words(type);
export const actionName = (action: string): string => ACTIONS[action] ?? words(action);
export const fieldName = (field: string): string => FIELDS[field] ?? words(field);

export function authorName(actor: AuditLogItem['actor']): string {
  if (actor.type === 'customer') return __('Customer', 'minpin');
  if (actor.type !== 'user') return __('System', 'minpin');
  return actor.name || (actor.id ? `#${actor.id}` : __('Unknown user', 'minpin'));
}

/** "Service “Haircut”", "Booking #12", "Settings “Payments”". */
export function recordTitle(entity: AuditLogItem['entity']): string {
  const name = recordName(entity.type);
  const label = entity.type === 'settings' && entity.label ? SETTINGS_TABS[entity.label] ?? words(entity.label) : entity.label;
  if (label) return sprintf(__('%1$s “%2$s”', 'minpin'), name, label);
  /* translators: 1: what the record is, e.g. "Booking", 2: its number. */
  return entity.id > 0 ? sprintf(__('%1$s #%2$d', 'minpin'), name, entity.id) : name;
}

const GONE = new Set(['deleted', 'force_deleted']);

/** The screen of the record, or null when there is none to open. */
export function recordRoute({ entity, action }: AuditLogItem): AppRoutePatch | null {
  if (entity.type === 'settings') {
    return { module: 'settings', ...(entity.label && SETTINGS_TABS[entity.label] ? { tab: entity.label } : {}) };
  }
  if (GONE.has(action)) return null;
  switch (entity.type) {
    case 'booking':
    case 'customer':
      return entity.id > 0 ? { module: `${entity.type}s`, view: 'detail', entityId: entity.id } : null;
    case 'service':
    case 'employee':
    case 'location':
    case 'coupon':
      return entity.id > 0 ? { module: `${entity.type}s`, view: 'edit', entityId: entity.id } : null;
    case 'payment':
    case 'refund':
      return entity.booking_id ? { module: 'bookings', view: 'detail', entityId: entity.booking_id } : null;
    case 'user':
      return { module: 'settings', tab: 'team' };
    default:
      return null;
  }
}

const shown = (field: string, value: AuditChange['from']): string => {
  if (value === null || value === undefined || value === '') return '—';
  const name = (code: string) => VALUES[field]?.[code] ?? code;
  // A user may have held several roles.
  return field === 'role' ? String(value).split(', ').map(name).join(', ') : name(String(value));
};

/** "Price: 10.00 → 12.00" for the fields with values, then the names of the others in one line. */
export function changeLines(changes: AuditChange[]): string[] {
  const named = changes.filter((c) => !('from' in c) && !('to' in c)).map((c) => fieldName(c.field));
  return [
    ...changes
      .filter((c) => 'from' in c || 'to' in c)
      .map((c) =>
        c.from === null || c.from === undefined
          ? `${fieldName(c.field)}: ${shown(c.field, c.to)}`
          : `${fieldName(c.field)}: ${shown(c.field, c.from)} → ${shown(c.field, c.to)}`,
      ),
    ...(named.length > 0 ? [sprintf(__('Changed: %s', 'minpin'), named.join(', '))] : []),
  ];
}
