// "When to send": how long before or after the visit the email goes out, and at what time of day.
import * as React from 'react';
import { __ } from '@wordpress/i18n';
import type { SettingField } from '@core/schemas/settings.schema';
import { FormSection } from '@web/components/patterns/FormSection';
import { GenericField, type FieldContext } from '../../GenericSection';

export function VisitTimeCard({ isAfter, fields, ctx }: { isAfter: boolean; fields: SettingField[]; ctx: FieldContext }) {
  return (
    <FormSection
      title={__('When to send', 'minpin')}
      description={
        isAfter
          ? __('One email for a booking, after its last visit. Customers who cancelled or did not come get none. Turning the email on does not write to people about earlier visits.', 'minpin')
          : __('Only for confirmed visits. A visit booked after that time gets no reminder. Turning the reminder on does not send those that were due before.', 'minpin')
      }
    >
      {fields.map((field) => <GenericField key={field.key} field={field} ctx={ctx} />)}
    </FormSection>
  );
}
