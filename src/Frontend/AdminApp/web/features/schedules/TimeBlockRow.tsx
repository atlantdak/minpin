import React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { BLOCK_TYPE_LABELS, type ScheduleBlock } from './schedule-schema';
import type { LocationOption } from './schedule-queries';
import { wallRange } from '@core/time/siteClock';

interface TimeBlockRowProps {
  block: ScheduleBlock;
  locations: LocationOption[];
  /** The viewer may not save a block without a location. */
  requireLocation?: boolean;
  /** A save was tried: a shift without a location says what it lacks. */
  showMissing?: boolean;
  /** Without a day off: the hours of one date. */
  timedOnly?: boolean;
  onChange: (updated: ScheduleBlock) => void;
  onRemove: () => void;
}

const TYPE_OPTIONS = Object.entries(BLOCK_TYPE_LABELS) as [ScheduleBlock['type'], string][];

/** With several locations a shift belongs to one of them: the booking form offers only the shifts of the chosen place. */
export const lacksPlace = (block: ScheduleBlock, locations: readonly LocationOption[]): boolean =>
  block.type === 'work' && !block.restricted && locations.length > 1 && block.location_id == null;

/** The end of the day. A time input can only say 00:00. */
const MIDNIGHT = '24:00';

export function TimeBlockRow({ block, locations, requireLocation = false, showMissing = false, timedOnly = false, onChange, onRemove }: TimeBlockRowProps) {
  if (block.restricted) {
    return (
      <div className="time-block time-block--restricted cat-block cat-block--elsewhere">
        <span>{block.type === 'work' ? __('Busy elsewhere', 'minpin') : BLOCK_TYPE_LABELS[block.type]}</span>
        {block.type !== 'day_off' && <span className="tabular-nums">{wallRange(block.start_time, block.end_time)}</span>}
      </div>
    );
  }

  const id = `minpin-block-${block.key}`;
  const kind = BLOCK_TYPE_LABELS[block.type];
  const timed = block.type !== 'day_off';
  const allDay = block.start_time === '00:00' && block.end_time === MIDNIGHT;
  const missing = showMissing && lacksPlace(block, locations);
  const backwards = timed && block.end_time <= block.start_time;
  return (
    <fieldset className={`time-block cat-block cat-block--${block.type}`}>
      <legend className="visually-hidden">{timed ? `${kind} ${wallRange(block.start_time, block.end_time)}` : kind}</legend>
      <div className="cat-block__top">
        <div className="field">
          <label className="field__label" htmlFor={`${id}-type`}>{__('Type', 'minpin')}</label>
          <select
            id={`${id}-type`}
            className="field__select"
            value={block.type}
            onChange={(e) => onChange({ ...block, type: (e.target as HTMLSelectElement).value as ScheduleBlock['type'] })}
          >
            {TYPE_OPTIONS.filter(([value]) => !timedOnly || value !== 'day_off').map(([value, label]) => <option key={value} value={value}>{label}</option>)}
          </select>
        </div>
        <button
          type="button"
          className="btn btn--ghost"
          onClick={onRemove}
          aria-label={timed ? sprintf(__('Remove %1$s %2$s', 'minpin'), kind.toLowerCase(), wallRange(block.start_time, block.end_time)) : sprintf(__('Remove %s', 'minpin'), kind.toLowerCase())}
        >
          {__('Remove', 'minpin')}
        </button>
      </div>

      {block.type === 'work' && (
        <label className="cat-check">
          <input
            type="checkbox"
            checked={allDay}
            onChange={(e) => onChange({
              ...block,
              ...((e.target as HTMLInputElement).checked ? { start_time: '00:00', end_time: MIDNIGHT } : { start_time: '09:00', end_time: '18:00' }),
            })}
          />
          <span>{__('All day', 'minpin')}</span>
        </label>
      )}
      {timed && !allDay && (
        <div className="cat-block__times">
          {([['start_time', __('From', 'minpin')], ['end_time', __('To', 'minpin')]] as const).map(([key, label]) => (
            <div className="field" key={key}>
              <label className="field__label" htmlFor={`${id}-${key}`}>{label}</label>
              <input
                id={`${id}-${key}`}
                type="time"
                className={`field__input${backwards && key === 'end_time' ? ' field__input--error' : ''}`}
                aria-invalid={(backwards && key === 'end_time') || undefined}
                aria-describedby={backwards ? `${id}-error` : undefined}
                value={block[key] === MIDNIGHT ? '00:00' : block[key]}
                onChange={(e) => {
                  const { value } = e.target as HTMLInputElement;
                  onChange({ ...block, [key]: key === 'end_time' && value === '00:00' ? MIDNIGHT : value });
                }}
              />
            </div>
          ))}
        </div>
      )}
      {backwards && <span className="field__error" id={`${id}-error`}>{__('The end must be after the start.', 'minpin')}</span>}

      {locations.length > 0 && (
        <div className="field">
          <label className="field__label" htmlFor={`${id}-place`}>{__('Location', 'minpin')}</label>
          <select
            id={`${id}-place`}
            className={`field__select${missing ? ' field__input--error' : ''}`}
            aria-invalid={missing || undefined}
            aria-describedby={missing ? `${id}-place-error` : undefined}
            value={block.location_id != null ? String(block.location_id) : ''}
            onChange={(e) => {
              const { value } = e.target as HTMLSelectElement;
              onChange({ ...block, location_id: value ? Number(value) : null });
            }}
          >
            {!requireLocation && (block.type !== 'work' || locations.length < 2) && <option value="">{__('— No location —', 'minpin')}</option>}
            {!requireLocation && block.type === 'work' && locations.length > 1 && block.location_id == null && (
              <option value="">{__('Choose a location', 'minpin')}</option>
            )}
            {locations.map((l) => <option key={l.id} value={String(l.id)}>{l.name}</option>)}
          </select>
          {missing && <span className="field__error" id={`${id}-place-error`}>{__('Choose a location: customers cannot book a shift without one.', 'minpin')}</span>}
        </div>
      )}
    </fieldset>
  );
}
