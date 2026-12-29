// The settings of one block of the email, in place of the list of blocks.
import * as React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import type { EmailCatalogItem } from '@core/schemas/emails.schema';
import type { SettingsValues } from '@core/schemas/settings.schema';
import { IconChevronDown, IconEyeOff, IconRotateCcw } from '@web/components/ui/Icons';
import type { EmailBlock } from '../../../routeParams';
import type { EmailsLinkProps } from '../useEmailsNav';
import { blockChanged } from './BlockList';
import { BLOCK_ICONS, blockDescription, blockTitle } from './blocks';
import { IconChevronLeft, IconChevronUp } from './designIcons';
import { DESIGN_ORDER, HIDDEN_KEYS, blockLookDiffers, blockPresetValues, presetOf } from './designKeys';
import { DesignNote } from './fields';
import { ButtonInspector } from './inspectors/ButtonInspector';
import { DetailsInspector } from './inspectors/DetailsInspector';
import { DividerInspector } from './inspectors/DividerInspector';
import { FooterInspector } from './inspectors/FooterInspector';
import { HeadingInspector } from './inspectors/HeadingInspector';
import { LogoInspector } from './inspectors/LogoInspector';
import { TextInspector } from './inspectors/TextInspector';
import type { InspectorProps } from './inspectors/types';
import type { Design } from './useDesign';

const INSPECTORS: Record<EmailBlock, React.ComponentType<InspectorProps>> = {
  logo: LogoInspector,
  header: HeadingInspector,
  content: TextInspector,
  details: DetailsInspector,
  button: ButtonInspector,
  divider: DividerInspector,
  footer: FooterInspector,
};

export interface BlockInspectorProps {
  design: Design;
  block: EmailBlock;
  email: EmailCatalogItem;
  backLink: EmailsLinkProps;
  onMove: (block: EmailBlock, to: number) => void;
  change: (changes: SettingsValues, notice: string) => void;
  /** The title takes the focus when the block opens. */
  titleRef: React.RefObject<HTMLHeadingElement>;
}

export function BlockInspector({ design, block, email, backLink, onMove, change, titleRef }: BlockInspectorProps) {
  const { ctx, catalog } = design;
  const Icon = BLOCK_ICONS[block];
  const Inspector = INSPECTORS[block];
  const title = blockTitle(block);
  const order = ctx.draft[DESIGN_ORDER] as string[];
  const place = order.indexOf(block);
  const hiddenKey = HIDDEN_KEYS[block];
  const hidden = hiddenKey !== undefined && ctx.draft[hiddenKey] === true;
  const styleName = presetOf(ctx.draft, catalog).label;

  return (
    <>
      <div className="eb-ins-hd">
        <a {...backLink} className="eb-back">
          <IconChevronLeft />
          {__('All blocks', 'minpin')}
        </a>
        {place >= 0 ? (
          <>
            <button type="button" className="eb-btn" aria-label={__('Move up', 'minpin')} disabled={place === 0} onClick={() => onMove(block, place - 1)}>
              <IconChevronUp />
            </button>
            <button
              type="button"
              className="eb-btn"
              aria-label={__('Move down', 'minpin')}
              disabled={place === order.length - 1}
              onClick={() => onMove(block, place + 1)}
            >
              <IconChevronDown size={16} />
            </button>
          </>
        ) : null}
      </div>
      <div className="eb-ins-title">
        <span className="eb-ic" aria-hidden="true">
          <Icon />
        </span>
        <h3 ref={titleRef} tabIndex={-1}>{title}</h3>
        {hiddenKey ? (
          <label className="field__toggle-wrap em-hd-tgl">
            <input
              type="checkbox"
              id={`${ctx.idPrefix}-${hiddenKey}`}
              checked={!hidden}
              /* translators: %s: a part of the email, e.g. "Logo". */
              aria-label={sprintf(__('Show “%s” in emails', 'minpin'), title)}
              onChange={(e) => design.set({ [hiddenKey]: !(e.target as HTMLInputElement).checked })}
            />
            <span className="field__toggle" aria-hidden="true" />
            <span aria-hidden="true">{__('Show', 'minpin')}</span>
          </label>
        ) : null}
      </div>
      <p className="eb-ins-desc">{blockDescription(block)}</p>
      <div className="eb-sec eb-fields">
        {hidden ? (
          <DesignNote icon={<IconEyeOff size={16} />}>{__('Hidden. Turn on “Show” to put it back in every email.', 'minpin')}</DesignNote>
        ) : null}
        <Inspector key={block} design={design} email={email} change={change} />
      </div>
      <div className="eb-ins-ft">
        <span>{blockChanged(design, block) ? __('Changed, not saved yet', 'minpin') : __('Saved', 'minpin')}</span>
        <button
          type="button"
          className="set-linkb eb-link"
          disabled={!blockLookDiffers(block, ctx.draft, catalog)}
          onClick={() =>
            change(
              blockPresetValues(block, ctx.draft, catalog),
              /* translators: 1: a part of the email, e.g. "Button", 2: the name of a style, e.g. "Classic". */
              sprintf(__('“%1$s” looks like in “%2$s” again.', 'minpin'), title, styleName),
            )
          }
        >
          <IconRotateCcw size={14} />
          {/* translators: %s: the name of a style, e.g. "Classic". */}
          {sprintf(__('Reset to “%s”', 'minpin'), styleName)}
        </button>
      </div>
    </>
  );
}
