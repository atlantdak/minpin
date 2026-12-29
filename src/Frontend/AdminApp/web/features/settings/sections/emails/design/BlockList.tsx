// The blocks of the email from top to bottom: drag to reorder, the eye hides
// one, the name opens its settings. The booking details sit inside the text.
import * as React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { IconAlertCircle, IconEye, IconEyeOff, IconGripVertical } from '@web/components/ui/Icons';
import { ChangedDot } from '../../../fields/FieldShell';
import { valuesEqual } from '../../../lib/draft';
import type { EmailBlock } from '../../../routeParams';
import type { EmailsLinkProps } from '../useEmailsNav';
import { BLOCK_ICONS, blockSummary, blockTitle } from './blocks';
import { IconLock } from './designIcons';
import { BLOCK_KEYS, DESIGN_ORDER, HIDDEN_KEYS } from './designKeys';
import type { Design } from './useDesign';
import { DRAG_ROW, useBlockDrag } from './useBlockDrag';

/** id of the link that opens a block. */
export const blockLinkId = (block: EmailBlock) => `eb-open-${block}`;

export interface BlockListProps {
  design: Design;
  linkTo: (block: EmailBlock) => EmailsLinkProps;
  onMove: (block: EmailBlock, to: number) => void;
}

export function blockChanged({ ctx }: Design, block: EmailBlock): boolean {
  return BLOCK_KEYS[block].some((key) => !valuesEqual(ctx.base[key], ctx.draft[key]));
}

export function BlockList({ design, linkTo, onMove }: BlockListProps) {
  const { ctx } = design;
  const order = ctx.draft[DESIGN_ORDER] as EmailBlock[];
  const { drag, list, handleProps } = useBlockDrag({ order, onMove: (id, to) => onMove(id as EmailBlock, to) });

  // A moved row may lose the focus on its way.
  const refocus = React.useRef<string | null>(null);
  React.useLayoutEffect(() => {
    if (refocus.current) document.getElementById(refocus.current)?.focus();
    refocus.current = null;
  }, [order]);

  const byKeyboard = (block: EmailBlock) => (event: React.KeyboardEvent<HTMLElement>) => {
    const step = event.key === 'ArrowUp' ? -1 : event.key === 'ArrowDown' ? 1 : 0;
    if (step === 0) return;
    event.preventDefault();
    refocus.current = `eb-move-${block}`;
    onMove(block, order.indexOf(block) + step);
  };

  const row = (block: EmailBlock) => {
    const Icon = BLOCK_ICONS[block];
    const title = blockTitle(block);
    const hiddenKey = HIDDEN_KEYS[block];
    const hidden = hiddenKey !== undefined && ctx.draft[hiddenKey] === true;
    const isDetails = block === 'details';
    const className = ['eb-item', isDetails && 'eb-item--child', hidden && 'is-hidden', drag?.id === block && 'is-drag'];
    return (
      <li key={block} className={className.filter(Boolean).join(' ')} {...(isDetails ? {} : { [DRAG_ROW]: block })}>
        {isDetails ? null : (
          <button
            type="button"
            id={`eb-move-${block}`}
            className="eb-btn eb-btn--grip"
            title={__('Drag, or press the up and down arrow keys', 'minpin')}
            /* translators: %s: a part of the email, e.g. "Logo". */
            aria-label={sprintf(__('Move %s', 'minpin'), title)}
            aria-describedby="eb-move-help"
            onKeyDown={byKeyboard(block)}
            {...handleProps(block)}
          >
            <IconGripVertical size={16} />
          </button>
        )}
        <span className="eb-ic" aria-hidden="true">
          <Icon />
        </span>
        <span className="eb-item__txt">
          <span className="eb-item__name">
            <a {...linkTo(block)} id={blockLinkId(block)} className="eb-item__link">
              {title}
            </a>
            {blockChanged(design, block) ? <ChangedDot /> : null}
            {BLOCK_KEYS[block].some((key) => ctx.errors[key]) ? (
              <span className="eb-item__err" role="img" aria-label={__('Needs a fix', 'minpin')}>
                <IconAlertCircle size={14} />
              </span>
            ) : null}
          </span>
          <span className="eb-item__sub">{hidden ? __('Hidden', 'minpin') : blockSummary(block, design)}</span>
        </span>
        {hiddenKey ? (
          <button
            type="button"
            className="eb-btn"
            aria-label={
              hidden
                ? /* translators: %s: a part of the email, e.g. "Logo". */ sprintf(__('Show %s', 'minpin'), title)
                : /* translators: %s: a part of the email, e.g. "Logo". */ sprintf(__('Hide %s', 'minpin'), title)
            }
            onClick={() => design.set({ [hiddenKey]: !hidden })}
          >
            {hidden ? <IconEyeOff size={16} /> : <IconEye size={16} />}
          </button>
        ) : (
          <span
            className="eb-item__lock"
            title={isDetails ? __('Shown where the text has {reservations_details}', 'minpin') : __('Every email has text', 'minpin')}
          >
            <IconLock size={14} />
          </span>
        )}
      </li>
    );
  };

  // The line marks where the dragged block will stand; none at its own place.
  const others = order.filter((block) => block !== drag?.id);
  const isMoving = drag !== null && drag.to !== order.indexOf(drag.id as EmailBlock);
  const target = isMoving ? others.at(drag.to) : null;
  const line = <li key="line" className="eb-drop-line" aria-hidden="true" />;

  return (
    <>
      <p id="eb-move-help" className="visually-hidden">
        {__('Press the up and down arrow keys to move it.', 'minpin')}
      </p>
      <ul ref={list} id={`${ctx.idPrefix}-${DESIGN_ORDER}`} className="eb-list" aria-label={__('Blocks of the email', 'minpin')} tabIndex={-1}>
        {order.flatMap((block) => [
          target === block ? line : null,
          row(block),
          block === 'content' ? row('details') : null,
        ])}
        {isMoving && !target ? line : null}
      </ul>
    </>
  );
}
