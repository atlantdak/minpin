// Client-side check of one settings field. The messages are the same ones the
// server's FieldValidator returns, so a field reads one wording either way.
import { __, sprintf } from '@wordpress/i18n';
import type { SettingField, SettingValue } from '@core/schemas/settings.schema';

const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
const URL_RE = /^https?:\/\/\S+$/;
const COLOR_RE = /^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/i;
/** FieldValidator::CUSTOM_FORMAT_MAX_LENGTH */
const CUSTOM_FORMAT_MAX_LENGTH = 64;

const isBlank = (value: SettingValue | undefined): boolean =>
  value === undefined || (typeof value === 'string' && value.trim() === '') || (Array.isArray(value) && value.length === 0);

function checkNumber(field: SettingField, value: SettingValue | undefined): string | null {
  const n = typeof value === 'number' ? value : typeof value === 'string' && value.trim() !== '' ? Number(value) : NaN;
  if (!Number.isInteger(n)) return __('Enter a whole number.', 'minpin');
  const { min, max } = field;
  const outside = (min !== null && n < min) || (max !== null && n > max);
  if (!outside) return null;
  if (min === null || max === null) return __('Enter a whole number.', 'minpin');
  if (field.key === 'default_time_step') {
    /* translators: 1: smallest number of minutes, 2: largest number of minutes. */
    return sprintf(__('Enter whole minutes from %1$d to %2$d.', 'minpin'), min, max);
  }
  /* translators: 1: smallest allowed number, 2: largest allowed number. */
  return sprintf(__('Enter a whole number from %1$d to %2$d.', 'minpin'), min, max);
}

function checkCustomFormat(field: SettingField, text: string): string | null {
  if (text.trim() === '') {
    if (field.key === 'date_format') return __('Enter a date format, for example F j, Y.', 'minpin');
    if (field.key === 'time_format') return __('Enter a time format, for example g:i a.', 'minpin');
    /* translators: %s: an example format, e.g. "F j, Y". */
    return sprintf(__('Enter a format, for example %s.', 'minpin'), String(field.default ?? ''));
  }
  if (text.length > CUSTOM_FORMAT_MAX_LENGTH || /[<>&]/.test(text)) {
    /* translators: %d: the longest format allowed, in characters. */
    return sprintf(__('Enter a format of up to %d characters.', 'minpin'), CUSTOM_FORMAT_MAX_LENGTH);
  }
  return null;
}

export function emailAddressError(address: string): string | null {
  return address === '' || EMAIL_RE.test(address) ? null : __('This doesn’t look like an email address.', 'minpin');
}

/** The error to show under the field, or null when the value is fine. */
export function validateField(field: SettingField, value: SettingValue | undefined): string | null {
  if (field.type === 'number') return checkNumber(field, value);

  if (field.required && isBlank(value)) return __('This can’t be empty.', 'minpin');

  if (field.type === 'list') {
    const items = Array.isArray(value) ? value : [];
    if (field.max_items !== null && items.length > field.max_items) {
      /* translators: %d: the most entries the list can hold. */
      return sprintf(__('Use at most %d entries.', 'minpin'), field.max_items);
    }
    return null;
  }

  // An entry of "items" is checked in its own window.
  if (['toggle', 'radio', 'checklist', 'items'].includes(field.type)) return null;

  const text = typeof value === 'string' ? value : value === undefined ? '' : String(value);

  if (field.type === 'select') {
    return field.allow_custom ? checkCustomFormat(field, text) : null;
  }

  // The server trims email, url and color before checking them.
  const trimmed = text.trim();
  if (field.type === 'email' && emailAddressError(trimmed)) return emailAddressError(trimmed);
  if (field.type === 'url' && trimmed !== '' && !URL_RE.test(trimmed)) {
    return __('Use a full address that starts with https://', 'minpin');
  }
  if (field.type === 'color' && !COLOR_RE.test(trimmed)) {
    return __('Use a color like #557da1.', 'minpin');
  }
  if (field.max_length !== null && text.length > field.max_length) {
    /* translators: %d: the most characters the field can hold. */
    return sprintf(__('Use at most %d characters.', 'minpin'), field.max_length);
  }
  return null;
}
