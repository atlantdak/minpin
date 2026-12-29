// "Email design" on the list of emails: a small live email, the main facts of
// the look and the way to its screen.
import * as React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import type { EmailCatalog } from '@core/schemas/emails.schema';
import { fieldsOf, type SettingsGroupSchema } from '@core/schemas/settings.schema';
import { useEmailPreview } from '@core/queries/useEmailTools';
import { useRestClient } from '@web/providers/RestClientProvider';
import { FormSection } from '@web/components/patterns/FormSection';
import { ChangedDot } from '../../fields/FieldShell';
import type { FieldContext } from '../../GenericSection';
import { valuesEqual } from '../../lib/draft';
import type { EmailBlock } from '../../routeParams';
import { blockTitle } from './design/blocks';
import { IconPalette } from './design/designIcons';
import { DESIGN_ORDER, HIDDEN_KEYS, isDesignKey, presetEdited, presetOf } from './design/designKeys';
import { currentLogo } from './design/logo';
import { draftToSend } from './lib/draftToSend';
import { PreviewFrame } from './PreviewFrame';
import { EXAMPLE_EMAIL } from './SenderCard';
import { DESIGN_LINK_ID, useEmailsNav } from './useEmailsNav';
import './design/emailDesign.css';

export interface EmailDesignSummaryProps {
  group: SettingsGroupSchema;
  ctx: FieldContext;
  catalog: EmailCatalog;
}

export function EmailDesignSummary({ group, ctx, catalog }: EmailDesignSummaryProps) {
  const nav = useEmailsNav();
  const { base, draft } = ctx;
  // The same request as the "Sender" card makes: one answer serves both.
  const { preview } = useEmailPreview(useRestClient(), EXAMPLE_EMAIL, draftToSend(group, base, draft).values);
  const thumb = React.useRef<HTMLDivElement>(null);
  React.useLayoutEffect(() => {
    thumb.current?.setAttribute('inert', '');
  }, []);
  const changed = Object.keys(fieldsOf(group)).some((key) => isDesignKey(key) && !valuesEqual(base[key], draft[key]));

  return (
    <FormSection
      title={__('Email design', 'minpin')}
      description={__('One look for every email: logo, colors, button and footer.', 'minpin')}
      className="em-flush"
    >
      <div className="em-dsum">
        <div ref={thumb} className="em-thumb" aria-hidden="true">
          {preview ? <PreviewFrame html={preview.html} device="desktop" title="" /> : <div className="em-frame sk-block" />}
        </div>
        <div className="em-dsum__txt">
          <Facts draft={draft} catalog={catalog} changed={changed} />
          <a {...nav.designLink()} id={DESIGN_LINK_ID} className="em-dsum__open">
            <IconPalette />
            {__('Open email design', 'minpin')}
          </a>
        </div>
      </div>
    </FormSection>
  );
}

function Facts({ draft, catalog, changed }: { draft: FieldContext['draft']; catalog: EmailCatalog; changed: boolean }) {
  const accent = String(draft.email_base_color);
  const logo = draft.design_logo_hidden === true ? __('Hidden', 'minpin') : currentLogo(draft, catalog)?.name;
  const shown = (draft[DESIGN_ORDER] as EmailBlock[]).filter((block) => {
    const key = HIDDEN_KEYS[block];
    return !key || draft[key] !== true;
  });
  return (
    <dl className="em-facts">
      <dt>{__('Style', 'minpin')}</dt>
      <dd>
        {presetOf(draft, catalog).label}
        {presetEdited(draft, catalog) ? <span className="em-row__tag">· {__('changed', 'minpin')}</span> : null}
        {changed ? <ChangedDot /> : null}
      </dd>
      <dt>{__('Colors', 'minpin')}</dt>
      <dd>
        {['email_base_color', 'email_bg_color', 'email_body_bg_color'].map((key) => (
          <span key={key} className="em-sw" style={{ background: String(draft[key]) }} aria-hidden="true" />
        ))}
        <span className="mono">{accent}</span>
      </dd>
      <dt>{__('Logo', 'minpin')}</dt>
      <dd>{logo ?? __('Site name as text', 'minpin')}</dd>
      <dt>{__('Button', 'minpin')}</dt>
      {/* translators: %s: the words on a button. */}
      <dd>{draft.design_button_hidden === true ? __('Hidden', 'minpin') : sprintf(__('“%s”', 'minpin'), String(draft.design_button_label))}</dd>
      <dt>{__('Blocks', 'minpin')}</dt>
      <dd>{shown.map(blockTitle).join(' · ')}</dd>
    </dl>
  );
}
