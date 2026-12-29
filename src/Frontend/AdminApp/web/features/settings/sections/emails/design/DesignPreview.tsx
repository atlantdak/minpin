// The preview beside the email design: any email, on a computer or a phone, in
// the light or the dark theme of an email app, with the chosen block outlined.
import * as React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import type { EmailCatalog, EmailCatalogItem } from '@core/schemas/emails.schema';
import type { SettingsValues } from '@core/schemas/settings.schema';
import type { EmailPreviewState } from '@core/queries/useEmailTools';
import { IconInfo, IconMoon, IconSun } from '@web/components/ui/Icons';
import { useMediaQuery } from '@web/hooks/useMediaQuery';
import type { EmailBlock } from '../../../routeParams';
import { emailStatus } from '../emailStatus';
import type { Sender } from '../InboxLine';
import { PreviewBody } from '../PreviewBody';
import type { PreviewDevice } from '../PreviewFrame';
import { Segmented } from '../Segmented';
import { blockTitle } from './blocks';
import { IconMonitor, IconSmartphone } from './designIcons';
import { HIDDEN_KEYS } from './designKeys';
import { hasBlock, markBlock } from './markBlock';

export interface DesignPreviewProps {
  email: EmailCatalogItem;
  catalog: EmailCatalog;
  draft: SettingsValues;
  sender: Sender;
  state: EmailPreviewState;
  block?: EmailBlock;
  dark: boolean;
  onDark: (dark: boolean) => void;
  onEmail: (key: string) => void;
}

/** The accent of the admin, as the theme has it now. */
function markColor(): string {
  return getComputedStyle(document.querySelector('.minpin-app') ?? document.documentElement).getPropertyValue('--brand-mark').trim();
}

export function DesignPreview({ email, catalog, draft, sender, state, block, dark, onDark, onEmail }: DesignPreviewProps) {
  const isPhone = useMediaQuery('(max-width: 767px)');
  const [device, setDevice] = React.useState<PreviewDevice>(isPhone ? 'phone' : 'desktop');
  const emailsTo = (audience: EmailCatalogItem['audience']) =>
    catalog.emails
      .filter((item) => item.audience === audience && item.channel === 'email')
      .map((item) => (
        <option key={item.key} value={item.key}>
          {emailStatus(item, catalog, draft[item.key] === true) === 'sends'
            ? item.label
            : /* translators: %s: the name of an email. */
              sprintf(__('%s (not sent now)', 'minpin'), item.label)}
        </option>
      ));
  const hidden = block && HIDDEN_KEYS[block] ? draft[HIDDEN_KEYS[block]] === true : false;
  const absent = block && !hidden && state.preview && !state.isUpdating && !hasBlock(state.preview.html, block);

  return (
    <section className="form-section em-flush em-preview" aria-label={__('Preview', 'minpin')}>
      <div className="form-section__hd ebar">
        <label className="ebar__email">
          <span className="ebar__label">{__('Preview', 'minpin')}</span>
          <select
            className="bk-select"
            aria-label={__('Email to preview', 'minpin')}
            value={email.key}
            onChange={(e) => onEmail((e.target as HTMLSelectElement).value)}
          >
            <optgroup label={__('To customers', 'minpin')}>{emailsTo('customer')}</optgroup>
            <optgroup label={__('To employees', 'minpin')}>{emailsTo('employee')}</optgroup>
            <optgroup label={__('To you', 'minpin')}>{emailsTo('admin')}</optgroup>
            {emailsTo('address').length > 0 ? <optgroup label={__('To other addresses', 'minpin')}>{emailsTo('address')}</optgroup> : null}
          </select>
        </label>
        <div className="ebar__views">
          <Segmented
            name="eb-device"
            label={__('Preview size', 'minpin')}
            iconsOnly
            value={device}
            onChange={setDevice}
            options={[
              { value: 'desktop', label: __('Desktop', 'minpin'), icon: <IconMonitor /> },
              { value: 'phone', label: __('Phone', 'minpin'), icon: <IconSmartphone /> },
            ]}
          />
          <Segmented
            name="eb-theme"
            label={__('Email app theme', 'minpin')}
            iconsOnly
            value={dark ? 'dark' : 'light'}
            onChange={(theme) => onDark(theme === 'dark')}
            options={[
              { value: 'light', label: __('Light', 'minpin'), icon: <IconSun size={16} /> },
              { value: 'dark', label: __('Dark', 'minpin'), icon: <IconMoon size={16} /> },
            ]}
          />
        </div>
      </div>
      <div className="form-section__bd">
        <PreviewBody
          email={email}
          sender={sender}
          state={state}
          device={device}
          dark={dark}
          decorate={(html) => markBlock(html, block, markColor())}
        >
          {dark ? (
            <p className="set-note set-note--info ebar__note">
              <IconMoon size={16} />
              <span>
                {draft.design_dark_mode === 'keep'
                  ? __('You asked email apps to keep your colors. Apple Mail does; some apps darken the email anyway.', 'minpin')
                  : __('Roughly how Apple Mail and Outlook show it in dark mode. Gmail on phones may darken it differently. Check that your logo stays visible.', 'minpin')}
              </span>
            </p>
          ) : null}
          {absent ? (
            <p className="set-note set-note--muted ebar__note">
              <IconInfo size={16} />
              {/* translators: 1: a part of an email, e.g. "Button", 2: the name of an email. */}
              <span>{sprintf(__('“%1$s” isn’t shown in “%2$s”.', 'minpin'), blockTitle(block), email.label)}</span>
            </p>
          ) : null}
        </PreviewBody>
        <p className="em-preview__ft">{__('A sample booking with your unsaved changes.', 'minpin')}</p>
      </div>
    </section>
  );
}
