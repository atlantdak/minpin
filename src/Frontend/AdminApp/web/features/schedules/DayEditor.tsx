import React, { useRef } from 'react';
import { __ } from '@wordpress/i18n';
import { TimeBlockRow } from './TimeBlockRow';
import { newBlock, type ScheduleBlock } from './schedule-schema';
import { closedElsewhere, dayFacts, setWorking } from './week';
import type { LocationOption } from './schedule-queries';

interface DayEditorProps {
  day: number;
  blocks: ScheduleBlock[];
  locations: LocationOption[];
  defaultLocationId: number | null;
  /** A colleague's day: only shifts at the locations offered here. */
  colleague?: boolean;
  showMissing?: boolean;
  onBlocksChange: (blocks: ScheduleBlock[]) => void;
  onCopyToWeekdays: () => void;
}

const ADD: [ScheduleBlock['type'], string, string, string][] = [
  ['work', __('Add work', 'minpin'), '09:00', '18:00'],
  ['break', __('Add break', 'minpin'), '15:00', '15:15'],
  ['lunch', __('Add lunch', 'minpin'), '13:00', '14:00'],
];

/** One day: the working switch, its blocks, and what can be added. Beside the week on a wide screen, in a sheet on a phone. */
export function DayEditor({ day, blocks, locations, defaultLocationId, colleague = false, showMissing = false, onBlocksChange, onCopyToWeekdays }: DayEditorProps) {
  const { working } = dayFacts(blocks);
  const closed = closedElsewhere(blocks);
  // What the switch took away, per day, so turning it back on returns the same hours.
  const before = useRef<Record<number, ScheduleBlock[]>>({});

  const toggle = (on: boolean) => {
    if (!on) before.current[day] = blocks;
    onBlocksChange((on && before.current[day]) || setWorking(blocks, on, defaultLocationId, colleague));
  };
  const add = (type: ScheduleBlock['type'], start_time: string, end_time: string) =>
    onBlocksChange([
      ...blocks.filter((b) => b.restricted || b.type !== 'day_off'),
      { ...newBlock(blocks.find((b) => b.location_id !== null)?.location_id ?? defaultLocationId), type, start_time, end_time },
    ]);

  return (
    <div className="cat-day">
      <label className="field__toggle-wrap">
        <input type="checkbox" checked={working} disabled={closed} onChange={(e) => toggle((e.target as HTMLInputElement).checked)} />
        <span className="field__toggle" />
        <span className="field__toggle-label">{colleague ? __('Works at your locations this day', 'minpin') : __('Working this day', 'minpin')}</span>
      </label>
      {closed && <p className="cat-note">{__('This day off is set outside your locations, so shifts cannot be added.', 'minpin')}</p>}

      {blocks.map((block, i) => (
        <TimeBlockRow
          key={block.key}
          block={block}
          locations={locations}
          requireLocation={colleague}
          showMissing={showMissing}
          onChange={(updated) => onBlocksChange(blocks.map((b, j) => (j === i ? updated : b)))}
          onRemove={() => onBlocksChange(blocks.filter((_, j) => j !== i))}
        />
      ))}

      {!closed && (!colleague || locations.length > 0) && <div className="cat-day__add">
        {ADD.map(([type, label, start, end]) => (
          <button key={type} type="button" className="btn btn--outline" onClick={() => add(type, start, end)}>{label}</button>
        ))}
      </div>}
      <button type="button" className="btn btn--ghost cat-day__copy" onClick={onCopyToWeekdays}>
        {__('Copy to Monday–Friday', 'minpin')}
      </button>
    </div>
  );
}
