// The Payments section. Every payment service is a card drawn from its REST
// description — a service another module adds gets one too. The time to pay
// stands next to them with a way to the confirmation mode it belongs to.
import * as React from 'react';
import { __ } from '@wordpress/i18n';
import type { SettingSection } from '@core/schemas/settings.schema';
import { FormSection } from '@web/components/patterns/FormSection';
import { Badge } from '@web/components/ui/Badge';
import { IconChevronRight } from '@web/components/ui/Icons';
import { Link } from '@web/router/Link';
import { GenericField, GroupWarning, type FieldContext } from '../GenericSection';
import { valuesEqual } from '../lib/draft';
import type { SectionBodyProps } from '../sectionRegistry';
import { WebhookGuide } from '../WebhookGuide';

const DEADLINE_SECTION = 'payment_deadline';

/** What is saved now: a switch not saved yet changes nothing for customers. */
function ServiceState({ section, ctx }: { section: SettingSection; ctx: FieldContext }) {
  const isOn = (suffix: string) => ctx.base[`${section.id}_${suffix}`] === true;
  if (!section.fields.some((f) => f.key === `${section.id}_enabled`)) return null;
  if (!isOn('enabled')) return <Badge className="set-state">{__('Off', 'minpin')}</Badge>;
  return isOn('test_mode') ? (
    <Badge tone="warning" withDot className="set-state">{__('Test mode', 'minpin')}</Badge>
  ) : (
    <Badge tone="success" withDot className="set-state">{__('On', 'minpin')}</Badge>
  );
}

function ServiceCard({ section, ctx }: { section: SettingSection; ctx: FieldContext }) {
  const { webhook } = section;
  // The webhook's secret or ID comes from the webhook the owner makes with this address.
  const before = webhook ? section.fields.findIndex((f) => f.key.includes('webhook')) : -1;
  const guide = webhook ? <WebhookGuide key="webhook" webhook={webhook} id={`${ctx.idPrefix}-${section.id}-webhook`} /> : null;
  // The server's warnings are about what is saved: with another mode or key they may be wrong.
  const isChanged = (key: string) => !valuesEqual(ctx.base[key], ctx.draft[key]);
  const switched = section.fields.some((f) => f.type === 'toggle' && isChanged(f.key));
  return (
    <FormSection
      title={section.label}
      description={section.description ?? undefined}
      headerExtra={<ServiceState section={section} ctx={ctx} />}
    >
      {section.fields.map((field, i) => (
        <React.Fragment key={field.key}>
          {i === before ? guide : null}
          <GenericField field={switched || isChanged(field.key) ? { ...field, warning: null } : field} ctx={ctx} />
        </React.Fragment>
      ))}
      {before === -1 ? guide : null}
    </FormSection>
  );
}

function DeadlineCard({ section, ctx }: { section: SettingSection; ctx: FieldContext }) {
  return (
    <FormSection title={section.label} description={section.description ?? undefined}>
      {section.fields.map((field) => (
        <GenericField key={field.key} field={field} ctx={ctx} />
      ))}
      <p className="field--full set-links">
        <Link to={{ module: 'settings', tab: 'booking', params: {} }} className="set-linkb">
          {__('Choose how bookings are confirmed', 'minpin')}
          <IconChevronRight size={14} />
        </Link>
      </p>
    </FormSection>
  );
}

export function PaymentsSection({ group, base, draft, setValue, touch, errors }: SectionBodyProps) {
  const ctx: FieldContext = { base, draft, setValue, touch, errors, idPrefix: `set-${group.id}` };
  return (
    <>
      <GroupWarning group={group} />
      {group.sections.map((section) =>
        section.id === DEADLINE_SECTION ? (
          <DeadlineCard key={section.id} section={section} ctx={ctx} />
        ) : (
          <ServiceCard key={section.id} section={section} ctx={ctx} />
        ),
      )}
    </>
  );
}
