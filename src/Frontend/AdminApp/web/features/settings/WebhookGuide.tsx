// What the owner enters on the side of the payment service: the address of the
// site to copy and the events to switch on.
import * as React from 'react';
import { __ } from '@wordpress/i18n';
import type { SettingWebhook } from '@core/schemas/settings.schema';
import { CopyAddress } from './CopyAddress';

export function WebhookGuide({ webhook, id }: { webhook: SettingWebhook; id: string }) {
  return (
    <div className="field field--full set-field">
      <CopyAddress id={id} label={__('Webhook address', 'minpin')} copyLabel={__('Copy the webhook address', 'minpin')} value={webhook.url} />
      {webhook.events.length > 0 ? (
        <>
          <p className="field__help set-help" id={`${id}-events`}>
            {__('Events to choose:', 'minpin')}
          </p>
          <ul className="set-events" aria-labelledby={`${id}-events`}>
            {webhook.events.map((event) => (
              <li key={event} className="mono">
                {event}
              </li>
            ))}
          </ul>
        </>
      ) : null}
    </div>
  );
}
