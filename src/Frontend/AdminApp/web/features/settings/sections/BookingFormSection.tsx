// The Booking form section (prototype secForm): how to put the form on the website,
// then cards in the order of the REST description: "Coupons" — the switch, a warning when coupons are off while
// some can still be used, and a way to the coupons screen; "Form layout" —
// which form the website uses, with its steps. The server sends no layout
// card when the site has no form to choose. A section it does not draw itself
// (an add-on's) is a generic card.
import * as React from 'react';
import { __ } from '@wordpress/i18n';
import type { SettingField, SettingSection } from '@core/schemas/settings.schema';
import { FormSection } from '@web/components/patterns/FormSection';
import { IconChevronRight } from '@web/components/ui/Icons';
import { Link } from '@web/router/Link';
import { useCan } from '@web/capabilities/useCan';
import { ToggleField } from '../fields/ToggleField';
import { SelectField } from '../fields/SelectField';
import { GenericCard, GenericField, fieldProps, type FieldContext } from '../GenericSection';
import type { SectionBodyProps } from '../sectionRegistry';
import { PlaceFormCard } from './form/PlaceFormCard';
import { ActiveCouponsNote } from './form/ActiveCouponsNote';

const COUPONS_KEY = 'allow_coupons';
const PRESET_KEY = 'default_form_preset_id';

function CouponsCard({ section, ctx }: { section: SettingSection; ctx: FieldContext }) {
  const canManage = useCan('minpin_manage_coupons');
  const couponsOff = ctx.draft[COUPONS_KEY] === false;
  return (
    <FormSection title={section.label} description={section.description ?? undefined}>
      {section.fields.map((field) =>
        field.key === COUPONS_KEY ? (
          <React.Fragment key={field.key}>
            <ToggleField {...fieldProps(field, ctx)} />
            {couponsOff && canManage ? <ActiveCouponsNote /> : null}
          </React.Fragment>
        ) : (
          <GenericField key={field.key} field={field} ctx={ctx} />
        ),
      )}
      {canManage ? (
        <p className="field--full set-links">
          <Link to={{ module: 'coupons' }} className="set-linkb">
            {__('Manage coupons', 'minpin')}
            <IconChevronRight size={14} />
          </Link>
        </p>
      ) : null}
    </FormSection>
  );
}

/** "4 steps: …" reads as a sentence under the list. */
function sentence(text: string): string {
  return /[.!?…]$/.test(text) ? text : `${text}.`;
}

function LayoutCard({ section, ctx }: { section: SettingSection; ctx: FieldContext }) {
  return (
    <FormSection title={section.label} description={section.description ?? undefined}>
      {section.fields.map((field: SettingField) => {
        if (field.key !== PRESET_KEY) return <GenericField key={field.key} field={field} ctx={ctx} />;
        const chosen = field.options.find((o) => o.value === String(ctx.draft[field.key] ?? ''));
        // The steps of the chosen form stand where the field's help would.
        const shown: SettingField = { ...field, help: chosen?.description ? sentence(chosen.description) : null };
        return (
          <React.Fragment key={field.key}>
            <SelectField {...fieldProps(shown, ctx)} />
            {field.options.length === 1 ? (
              <div className="field set-field set-field--aside">
                <p className="field__help set-help">
                  {__('You have one form layout so far. More layouts can be added later.', 'minpin')}
                </p>
              </div>
            ) : null}
          </React.Fragment>
        );
      })}
    </FormSection>
  );
}

export function BookingFormSection({ group, base, draft, setValue, touch, errors }: SectionBodyProps) {
  const ctx: FieldContext = { base, draft, setValue, touch, errors, idPrefix: `set-${group.id}` };
  return (
    <>
      <PlaceFormCard />
      {group.sections.map((section) => {
        const keys = section.fields.map((f) => f.key);
        if (keys.includes(COUPONS_KEY)) return <CouponsCard key={section.id} section={section} ctx={ctx} />;
        if (keys.includes(PRESET_KEY)) return <LayoutCard key={section.id} section={section} ctx={ctx} />;
        return <GenericCard key={section.id} section={section} ctx={ctx} />;
      })}
    </>
  );
}
