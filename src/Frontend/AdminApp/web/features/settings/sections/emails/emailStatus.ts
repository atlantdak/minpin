// What the list and the editor say about an email: whether it goes out in the
// current confirmation mode, when, and whether its words are the owner's own.
import { __, _n, sprintf } from '@wordpress/i18n';
import type { ConfirmationMode, EmailCatalog, EmailCatalogItem } from '@core/schemas/emails.schema';
import type { SettingsValues } from '@core/schemas/settings.schema';
import { valuesEqual } from '../../lib/draft';

/** Texts of an email: the settings are `<email>_<part>`, '' = the standard text. */
export const TEXT_PARTS = ['subject', 'heading', 'text'] as const;
export type TextPart = (typeof TEXT_PARTS)[number];

export type EmailStatus = 'no_channel' | 'sends' | 'off' | 'idle' | 'needs_online_cancel' | 'needs_accounts';

export function isInMode(email: EmailCatalogItem, mode: ConfirmationMode): boolean {
  return email.modes.includes(mode);
}

export function emailStatus(email: EmailCatalogItem, catalog: EmailCatalog, on: boolean): EmailStatus {
  if (!isInMode(email, catalog.confirmation_mode)) return 'idle';
  if (!catalog.channels.some((channel) => channel.id === email.channel)) return 'no_channel';
  if (email.requires === 'online_cancel' && !catalog.online_cancel) return 'needs_online_cancel';
  if (email.requires === 'account_creation' && catalog.account_creation === 'account_creation_disabled') return 'needs_accounts';
  return on ? 'sends' : 'off';
}

export function statusLabel(status: EmailStatus): string {
  switch (status) {
    case 'sends': return __('Sends', 'minpin');
    case 'off': return __('Off', 'minpin');
    case 'idle': return __('Not sent in this mode', 'minpin');
    case 'no_channel':
    case 'needs_online_cancel':
    case 'needs_accounts': return __('Not sent', 'minpin');
  }
}

/** Names of the modes as Settings › Booking has them. */
export function modeName(mode: ConfirmationMode): string {
  switch (mode) {
    case 'auto': return __('Confirm immediately', 'minpin');
    case 'manual': return __('I confirm manually', 'minpin');
    case 'payment': return __('Confirm after payment', 'minpin');
  }
}

/** “Confirm immediately” or “I confirm manually” — the modes an email goes out in. */
export function modeNames(email: EmailCatalogItem): string {
  /* translators: between the names of two modes: “Confirm immediately” or “I confirm manually”. */
  return email.modes.map((mode) => `“${modeName(mode)}”`).join(` ${__('or', 'minpin')} `);
}

/** Settings of the emails sent before or after a visit: the hours, and the time of day ('' = that of the visit). */
export const leadKey = (key: string): string => `${key}_lead_hours`;
export const sendAtKey = (key: string): string => `${key}_send_at`;

/** `values`: the draft, for an email whose time the owner chooses. */
export function whenText(email: EmailCatalogItem, mode: ConfirmationMode, values: SettingsValues = {}): string {
  const hours = values[leadKey(email.key)];
  if (typeof hours === 'number') {
    const when = email.timed === 'after'
      ? /* translators: %d: number of hours. */
        sprintf(_n('%d hour after the last visit of a booking.', '%d hours after the last visit of a booking.', hours, 'minpin'), hours)
      : /* translators: %d: number of hours. */
        sprintf(_n('%d hour before a confirmed visit.', '%d hours before a confirmed visit.', hours, 'minpin'), hours);
    const at = values[sendAtKey(email.key)];
    /* translators: %s: a time of day, e.g. "18:00". */
    return at ? `${when} ${sprintf(__('Goes out at %s.', 'minpin'), String(at))}` : when;
  }
  return email.when.all ?? email.when[mode] ?? email.when[email.modes[0]] ?? '';
}

export function idleText(email: EmailCatalogItem, mode: ConfirmationMode): string {
  /* translators: 1: names of confirmation modes, 2: when the email goes out. */
  return sprintf(__('Sent with %1$s. %2$s', 'minpin'), modeNames(email), whenText(email, mode));
}

export function audienceName(audience: EmailCatalogItem['audience']): string {
  switch (audience) {
    case 'customer': return __('The customer', 'minpin');
    case 'employee': return __('The employee of the visit', 'minpin');
    case 'admin': return __('You and your team', 'minpin');
    case 'address': return __('Other addresses', 'minpin');
  }
}

/** A channel whose add-on is off has only its id. */
export function channelName(catalog: EmailCatalog, id: string): string {
  return catalog.channels.find((channel) => channel.id === id)?.label ?? id;
}

export function hasOwnText(values: SettingsValues, key: string): boolean {
  return TEXT_PARTS.some((part) => (values[`${key}_${part}`] ?? '') !== '');
}

export function isEmailChanged(base: SettingsValues, draft: SettingsValues, key: string): boolean {
  return [key, leadKey(key), sendAtKey(key), ...TEXT_PARTS.map((part) => `${key}_${part}`), `${key}_recipients`].some((k) => !valuesEqual(base[k], draft[k]));
}
