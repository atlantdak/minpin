// The Developer section (prototype secDeveloper): "Trusted proxies" as one
// muted card folded by default — the heading is the toggle and says how many
// addresses there are. It opens by itself when the list has an error. A
// single address typed in gets its mask (/32, /128): the server wants one.
// A section it does not draw itself (an add-on's) is a generic card.
import * as React from 'react';
import { useEffect, useState } from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import type { SettingField, SettingSection } from '@core/schemas/settings.schema';
import { FormSection } from '@web/components/patterns/FormSection';
import { IconChevronRight } from '@web/components/ui/Icons';
import { ListField } from '../fields/ListField';
import { ChangedDot } from '../fields/FieldShell';
import { GenericCard, fieldProps, type FieldContext } from '../GenericSection';
import { normalizeProxyEntry } from '../lib/proxies';
import type { SectionBodyProps } from '../sectionRegistry';

const PROXIES_KEY = 'trusted_proxies';

function ProxiesCard({ field, ctx }: { field: SettingField; ctx: FieldContext }) {
  const [open, setOpen] = useState(false);
  const error = ctx.errors[field.key] ?? null;
  useEffect(() => {
    if (error) setOpen(true);
  }, [error]);

  const props = fieldProps(field, ctx);
  const items = Array.isArray(props.value) ? props.value : [];
  const bodyId = `${ctx.idPrefix}-${field.key}-bd`;
  /* translators: %d: how many addresses are in the list. */
  const count = items.length > 0 ? sprintf(_n('%d address', '%d addresses', items.length, 'minpin'), items.length) : __('Empty', 'minpin');

  return (
    <FormSection
      className="form-section--muted"
      bodyId={bodyId}
      collapsed={!open}
      title={
        <button
          type="button"
          className="form-section__tg"
          aria-expanded={open}
          aria-controls={bodyId}
          onClick={() => setOpen((v) => !v)}
        >
          <IconChevronRight size={16} />
          <span className="form-section__tg-txt">
            <span className="form-section__tg-l">
              {field.label}
              {props.changed ? <ChangedDot /> : null}
            </span>
            <span className="form-section__desc form-section__tg-d">
              {/* translators: %s: "3 addresses" or "Empty". */}
              {sprintf(__('%s · for sites behind Cloudflare or a load balancer', 'minpin'), count)}
            </span>
          </span>
        </button>
      }
    >
      {field.help ? <p className="field--full set-dev-help">{field.help}</p> : null}
      <ListField
        {...props}
        field={{ ...field, help: __('IPv4 or IPv6, a single address or a range in CIDR form.', 'minpin') }}
        hideLabel
        normalizeItem={normalizeProxyEntry}
        emptyText={__('No trusted proxies — visitor addresses are taken as they arrive.', 'minpin')}
      />
    </FormSection>
  );
}

export function DeveloperSection({ group, base, draft, setValue, touch, errors }: SectionBodyProps) {
  const ctx: FieldContext = { base, draft, setValue, touch, errors, idPrefix: `set-${group.id}` };
  return (
    <>
      {group.sections.map((section: SettingSection) => {
        const proxies = section.fields.length === 1 && section.fields[0].key === PROXIES_KEY && section.fields[0].type === 'list'
          ? section.fields[0]
          : null;
        return proxies ? (
          <ProxiesCard key={section.id} field={proxies} ctx={ctx} />
        ) : (
          <GenericCard key={section.id} section={section} ctx={ctx} />
        );
      })}
    </>
  );
}
