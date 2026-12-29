// "Confirming bookings" (prototype secBooking → confirm): the modes as cards
// labelled by the card heading; the "changed" dot sits in the heading. Without
// a working online payment the "after payment" mode comes only while it is
// saved, with a warning: its card says "Not available yet" and explains itself.
import * as React from 'react';
import { __ } from '@wordpress/i18n';
import type { SettingOption, SettingSection } from '@core/schemas/settings.schema';
import { FormSection } from '@web/components/patterns/FormSection';
import { Badge } from '@web/components/ui/Badge';
import { RadioCardsField } from '../../fields/RadioCardsField';
import { ChangedDot } from '../../fields/FieldShell';
import { GenericField, fieldProps, type FieldContext } from '../../GenericSection';
import { valuesEqual } from '../../lib/draft';

const MODE_KEY = 'confirmation_mode';

export function ConfirmationCard({ section, ctx }: { section: SettingSection; ctx: FieldContext }) {
  const titleId = `set-h-${section.id}`;
  const mode = section.fields.find((f) => f.key === MODE_KEY);
  const changed = mode ? !valuesEqual(ctx.base[MODE_KEY], ctx.draft[MODE_KEY]) : false;
  const paymentBroken = Boolean(mode?.warning) && (mode?.options.some((o) => o.value === 'payment') ?? false);

  const decor = (option: SettingOption) =>
    paymentBroken && option.value === 'payment'
      ? {
          className: 'rcard--warn',
          badge: (
            <Badge tone="warning" withDot>
              {__('Not available yet', 'minpin')}
            </Badge>
          ),
          description: mode?.warning ?? option.description,
        }
      : null;

  return (
    <FormSection
      titleId={titleId}
      title={
        <>
          {section.label}
          {changed ? <> <ChangedDot /></> : null}
        </>
      }
      description={section.description ?? undefined}
    >
      {section.fields.map((field) =>
        field.key === MODE_KEY ? (
          <RadioCardsField
            key={field.key}
            {...fieldProps(paymentBroken ? { ...field, warning: null } : field, ctx)}
            labelledBy={titleId}
            optionDecor={decor}
          />
        ) : (
          <GenericField key={field.key} field={field} ctx={ctx} />
        ),
      )}
    </FormSection>
  );
}
