// A settings section drawn straight from its REST description: each section
// of the description is a card, each field a typed SettingsField. Used for
// groups without a body of their own (add-on groups)
// and, card by card, for the parts of an own body it does not draw itself.
import * as React from 'react';
import { FormSection } from '@web/components/patterns/FormSection';
import type { SettingField, SettingSection, SettingsGroupSchema } from '@core/schemas/settings.schema';
import { IconAlertTriangle } from '@web/components/ui/Icons';
import { ConnectAccount, ConnectSteps } from './ConnectAccount';
import { SectionCheck } from './SectionCheck';
import { SettingsField } from './fields/SettingsField';
import type { SettingsFieldAllProps } from './fields/types';
import { valuesEqual } from './lib/draft';
import type { SectionBodyProps } from './sectionRegistry';
import { SectionLog } from './SectionLog';
import { PreviewButton } from './PreviewButton';
import { WebhookGuide } from './WebhookGuide';

/** A searchable list takes the whole row, like the other wide controls. */
const isWide = (field: SettingField): boolean => field.type === 'select' && field.searchable;

export type FieldContext = Pick<SectionBodyProps, 'base' | 'draft' | 'setValue' | 'touch' | 'errors'> & {
  idPrefix: string;
};

/** The props every typed field of a section gets from the section's state. */
export function fieldProps(field: SettingField, ctx: FieldContext): SettingsFieldAllProps {
  return {
    field,
    value: ctx.draft[field.key],
    savedValue: ctx.base[field.key],
    onChange: (value) => ctx.setValue(field.key, value),
    onBlur: () => ctx.touch(field.key),
    error: ctx.errors[field.key] ?? null,
    changed: !valuesEqual(ctx.base[field.key], ctx.draft[field.key]),
    idPrefix: ctx.idPrefix,
    full: isWide(field),
  };
}

export function GenericField({ field, ctx }: { field: SettingField; ctx: FieldContext }) {
  return <SettingsField {...fieldProps(field, ctx)} />;
}

const changesOf = ({ base, draft }: FieldContext) =>
  Object.fromEntries(Object.entries(draft).filter(([key, value]) => !valuesEqual(base[key], value)));

/** What the server says about the whole group. */
export function GroupWarning({ group }: { group: SettingsGroupSchema }) {
  return group.warning ? (
    <p className="set-note set-note--warn set-note--page">
      <IconAlertTriangle size={16} />
      <span>{group.warning}</span>
    </p>
  ) : null;
}

/** One section of the description as a card. */
export function GenericCard({ section, ctx }: { section: SettingSection; ctx: FieldContext }) {
  const isChanged = section.fields.some((f) => !valuesEqual(ctx.base[f.key], ctx.draft[f.key]));
  return (
    <FormSection title={section.label} description={section.description ?? undefined} className={section.log ? 'em-flush' : undefined}>
      {section.webhook ? <WebhookGuide webhook={section.webhook} id={`${ctx.idPrefix}-${section.id}-webhook`} /> : null}
      {section.connect ? <ConnectSteps connect={section.connect} id={`${ctx.idPrefix}-${section.id}-address`} /> : null}
      {section.fields.map((field) => (
        <GenericField key={field.key} field={field} ctx={ctx} />
      ))}
      {section.connect ? <ConnectAccount connect={section.connect} isChanged={isChanged} /> : null}
      {section.check ? <SectionCheck check={section.check} isChanged={isChanged} id={`${ctx.idPrefix}-${section.id}-check`} /> : null}
      {section.preview ? <PreviewButton preview={section.preview} changes={changesOf(ctx)} /> : null}
      {section.log ? <SectionLog log={section.log} /> : null}
    </FormSection>
  );
}

export function GenericSection({ group, base, draft, setValue, touch, errors }: SectionBodyProps) {
  const ctx: FieldContext = { base, draft, setValue, touch, errors, idPrefix: `set-${group.id}` };
  return (
    <>
      <GroupWarning group={group} />
      {group.sections.map((section) => (
        <GenericCard key={section.id} section={section} ctx={ctx} />
      ))}
    </>
  );
}
