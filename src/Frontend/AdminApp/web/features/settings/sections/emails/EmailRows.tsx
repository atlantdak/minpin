// Emails of one audience: those the current confirmation mode sends, then the rest.
import * as React from 'react';
import { __ } from '@wordpress/i18n';
import type { ConfirmationMode, EmailCatalog, EmailCatalogItem } from '@core/schemas/emails.schema';
import type { SettingField } from '@core/schemas/settings.schema';
import type { FieldContext } from '../../GenericSection';
import { EmailRow } from './EmailRow';
import { isInMode } from './emailStatus';

export interface EmailRowsProps {
  audience: EmailCatalogItem['audience'];
  catalog: EmailCatalog;
  fields: Record<string, SettingField>;
  ctx: FieldContext;
}

function activeTitle(mode: ConfirmationMode): string {
  switch (mode) {
    case 'auto': return __('Sent while bookings are confirmed immediately', 'minpin');
    case 'manual': return __('Sent while you confirm bookings yourself', 'minpin');
    case 'payment': return __('Sent while bookings are confirmed after payment', 'minpin');
  }
}

export function EmailRows({ audience, catalog, fields, ctx }: EmailRowsProps) {
  const mode = catalog.confirmation_mode;
  const emails = catalog.emails.filter((email) => email.audience === audience && fields[email.key]);
  const idle = emails.filter((email) => !isInMode(email, mode));
  const group = (id: string, title: string | null, list: EmailCatalogItem[]) =>
    list.length === 0 ? null : (
      <div className={`em-group em-group--${id}`}>
        {title ? <h4 className="em-grp" id={`em-grp-${audience}-${id}`}>{title}</h4> : null}
        <ul className="em-rows" aria-labelledby={title ? `em-grp-${audience}-${id}` : undefined}>
          {list.map((email) => (
            <EmailRow key={email.key} email={email} catalog={catalog} field={fields[email.key]} ctx={ctx} />
          ))}
        </ul>
      </div>
    );
  return (
    <>
      {group('active', idle.length > 0 ? activeTitle(mode) : null, emails.filter((email) => isInMode(email, mode)))}
      {group('idle', __('Not sent in this mode', 'minpin'), idle)}
    </>
  );
}
