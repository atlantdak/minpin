// "Sender": who the emails come from, with an example line of an inbox.
import * as React from 'react';
import { __ } from '@wordpress/i18n';
import { fieldsOf, type SettingField, type SettingsGroupSchema } from '@core/schemas/settings.schema';
import { useEmailPreview } from '@core/queries/useEmailTools';
import { useRestClient } from '@web/providers/RestClientProvider';
import { FormSection } from '@web/components/patterns/FormSection';
import { GenericField, type FieldContext } from '../../GenericSection';
import { InboxLine, senderOf } from './InboxLine';
import { draftToSend } from './lib/draftToSend';

/** The email shown as an example on the list. */
export const EXAMPLE_EMAIL = 'customer_new_booking';

export function SenderCard({ group, fields, ctx }: { group: SettingsGroupSchema; fields: SettingField[]; ctx: FieldContext }) {
  const client = useRestClient();
  const { values } = draftToSend(group, ctx.base, ctx.draft);
  const { preview, error } = useEmailPreview(client, EXAMPLE_EMAIL, values);
  return (
    <FormSection title={__('Sender', 'minpin')} description={__('How your emails show up in the customer’s inbox.', 'minpin')}>
      {fields.map((field) => (
        <GenericField key={field.key} field={field} ctx={ctx} />
      ))}
      <div className="pv">
        <span className="pv__l">{__('In the inbox', 'minpin')}</span>
        <InboxLine sender={senderOf(fieldsOf(group), ctx.draft)} preview={preview} failed={error !== null} />
      </div>
    </FormSection>
  );
}
