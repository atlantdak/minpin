// One line of an inbox: who the email comes from, its subject and first words.
import * as React from 'react';
import { __ } from '@wordpress/i18n';
import type { EmailPreview } from '@core/schemas/emails.schema';
import type { SettingField, SettingsValues } from '@core/schemas/settings.schema';

export interface Sender {
  name: string;
  address: string;
}

/** The sender as emails will have it: empty settings fall back as on the server. */
export function senderOf(fields: Record<string, SettingField>, draft: SettingsValues): Sender {
  const own = (key: string) => String(draft[key] ?? '').trim();
  const fallback = (key: string) => fields[key]?.fallback ?? '';
  return {
    name: own('from_name') || fallback('from_name'),
    // An empty "From email" is the address for booking notifications.
    address: own('from_email') || own('admin_email') || fallback('admin_email') || fallback('from_email'),
  };
}

function initials(name: string): string {
  return name.split(/\s+/).filter(Boolean).slice(0, 2).map((word) => Array.from(word)[0]).join('').toUpperCase() || 'B';
}

export function InboxLine({ sender, preview, failed = false }: { sender: Sender; preview: EmailPreview | undefined; failed?: boolean }) {
  return (
    <div className="em-inbox">
      <span className="em-inbox__av" aria-hidden="true">{initials(sender.name)}</span>
      <span className="em-inbox__from">
        {sender.name} <span>&lt;{sender.address}&gt;</span>
      </span>
      <span className="em-inbox__subj">
        {preview ? (
          <>
            <b>{preview.subject}</b>
            {preview.snippet ? ` — ${preview.snippet}` : null}
          </>
        ) : failed ? (
          __('The example could not be loaded.', 'minpin')
        ) : (
          '…'
        )}
      </span>
    </div>
  );
}
