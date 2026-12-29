// VisitChip.tsx — a visit in one line, for the cells of a week and a month.
import React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { clockText } from './calendarDates';
import type { Block } from './calendarLayout';
import type { CalendarViewProps } from './viewProps';
import { blockLabel, blockWho, statusLook } from './visitWords';

type Props = Pick<CalendarViewProps, 'names' | 'timeFormat' | 'onOpen'> & { block: Block };

export function VisitChip({ block, names, timeFormat, onOpen }: Props) {
  return (
    <button
      type="button"
      className="cal-chip"
      {...statusLook(block)}
      aria-label={blockLabel(block, names, timeFormat)}
      onClick={(e) => onOpen(block, e.currentTarget as HTMLElement)}
    >
      <b>{block.before
        ? sprintf(/* translators: %s: when a visit that began the day before ends. */ __('until %s', 'minpin'), clockText(block.end, timeFormat))
        : clockText(block.start, timeFormat)}</b> <span>{blockWho(block)}</span>
    </button>
  );
}
