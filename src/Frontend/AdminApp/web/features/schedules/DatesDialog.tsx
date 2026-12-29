// A day off, a holiday or special hours. When people are already booked on the dates, they are
// listed and the save has to be repeated on purpose; the bookings themselves stay.
import React, { useId, useState } from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Dialog } from '@web/components/overlay/Dialog';
import { Segmented } from '@web/components/ui/Segmented';
import { IconAlertTriangle } from '@web/components/ui/Icons';
import { Link } from '@web/router/Link';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { useOptionalBootPayload } from '@web/providers/BootProvider';
import { siteToday } from '@web/features/bookings/filters/bookingDateRange';
import { formatSiteTime, formatWhenPrimary } from '@web/features/bookings/bookingRowFormat';
import { TimeBlockRow, lacksPlace } from './TimeBlockRow';
import { newBlock, type ScheduleBlock } from './schedule-schema';
import { affectedBy, blocksToHours, EVERYONE, hoursToBlocks, useSaveException, type Affected, type ScheduleException } from './exceptions';
import type { LocationOption } from './schedule-queries';

interface Props {
  /** null: new dates. */
  initial: ScheduleException | null;
  employee: { id: number; name: string };
  allLocations: LocationOption[];
  locations: LocationOption[];
  defaultLocationId: number | null;
  forEveryone: boolean;
  onClose: () => void;
}

/** Who the dates are for: the employee, everyone, or everyone at one location. */
const SELF = 'self';
const ALL = 'all';

export function DatesDialog({ initial, employee, allLocations, locations, defaultLocationId, forEveryone, onClose }: Props) {
  const id = useId();
  const boot = useOptionalBootPayload();
  const zone = boot?.env.timezone ?? 'UTC';
  const locale = boot?.env.localeBcp47 ?? 'en-US';
  const today = siteToday(zone, new Date());
  const { addNotice } = useAppNotices();
  const save = useSaveException();

  const [who, setWho] = useState(initial?.employee_id !== EVERYONE ? SELF : initial.location_id === null ? ALL : String(initial.location_id));
  const [type, setType] = useState<ScheduleException['type']>(initial?.type ?? 'day_off');
  const [from, setFrom] = useState(initial?.start_date ?? today);
  const [to, setTo] = useState(initial?.end_date ?? today);
  const [blocks, setBlocks] = useState<ScheduleBlock[]>(initial?.type === 'hours' ? hoursToBlocks(initial.hours) : [newBlock(defaultLocationId)]);
  const [error, setError] = useState<string | null>(null);
  const [showMissing, setShowMissing] = useState(false);
  const [affected, setAffected] = useState<Affected | null>(null);

  // The answer was about the dates as they were sent.
  const edit = <T,>(set: (value: T) => void) => (value: T) => { set(value); setError(null); setAffected(null); };
  const everyone = who !== SELF;
  const kind = everyone ? 'day_off' : type;

  const submit = () => {
    setError(null);
    if (kind === 'hours' && blocks.some((b) => lacksPlace(b, locations))) {
      setShowMissing(true);
      return;
    }
    save.mutate({
      id: initial?.id,
      employee_id: everyone ? EVERYONE : employee.id,
      location_id: everyone && who !== ALL ? Number(who) : null,
      start_date: from,
      end_date: to,
      type: kind,
      hours: kind === 'hours' ? blocksToHours(blocks) : [],
      confirm: affected !== null,
    }, {
      onSuccess: () => { addNotice('success', __('Dates saved', 'minpin')); onClose(); },
      onError: (err) => {
        const visits = affectedBy(err);
        setAffected(visits);
        setError(visits ? null : err.message);
      },
    });
  };

  const add = (kindOf: ScheduleBlock['type'], start_time: string, end_time: string) =>
    edit(setBlocks)([...blocks, { ...newBlock(blocks[0]?.location_id ?? defaultLocationId), type: kindOf, start_time, end_time }]);

  return (
    <Dialog
      open
      onClose={onClose}
      closeOnScrim={false}
      title={initial ? __('Change dates', 'minpin') : __('Add dates', 'minpin')}
      description={everyone ? undefined : employee.name}
      footer={(
        <>
          <button type="button" className="btn btn--outline" onClick={onClose}>{__('Cancel', 'minpin')}</button>
          <button type="button" className="btn btn--primary" disabled={save.isPending || !from || !to} onClick={submit}>
            {save.isPending ? __('Saving…', 'minpin') : affected ? __('Save anyway', 'minpin') : __('Save', 'minpin')}
          </button>
        </>
      )}
    >
      <div className="cat-day">
        {forEveryone && !initial && (
          <div className="field">
            <label className="field__label" htmlFor={`${id}-who`}>{__('Who is away', 'minpin')}</label>
            <select id={`${id}-who`} className="field__select" value={who} onChange={(e) => edit(setWho)((e.target as HTMLSelectElement).value)}>
              <option value={SELF}>{employee.name}</option>
              <option value={ALL}>{__('Everyone: the business is closed', 'minpin')}</option>
              {allLocations.length > 1 && allLocations.map((l) => (
                /* translators: %s: name of a location. */
                <option key={l.id} value={String(l.id)}>{sprintf(__('Everyone at %s', 'minpin'), l.name)}</option>
              ))}
            </select>
          </div>
        )}
        {!everyone && (
          <Segmented
            ariaLabel={__('What is different', 'minpin')}
            options={[{ id: 'day_off', label: __('Day off', 'minpin') }, { id: 'hours', label: __('Special hours', 'minpin') }]}
            value={type}
            onChange={(value) => edit(setType)(value as ScheduleException['type'])}
          />
        )}

        <div className="cat-block__times">
          <div className="field">
            <label className="field__label" htmlFor={`${id}-from`}>{__('First day', 'minpin')}</label>
            <input
              id={`${id}-from`}
              type="date"
              className="field__input"
              min={initial && initial.start_date < today ? undefined : today}
              value={from}
              onChange={(e) => {
                const { value } = e.target as HTMLInputElement;
                // One day stays one day; a period never ends before it starts.
                if (to === from || to < value) setTo(value);
                edit(setFrom)(value);
              }}
            />
          </div>
          <div className="field">
            <label className="field__label" htmlFor={`${id}-to`}>{__('Last day', 'minpin')}</label>
            <input id={`${id}-to`} type="date" className="field__input" min={from} value={to} onChange={(e) => edit(setTo)((e.target as HTMLInputElement).value)} />
          </div>
        </div>

        {kind === 'hours' && (
          <>
            <p className="cat-note">{__('These hours replace the usual ones on every day of the period.', 'minpin')}</p>
            {blocks.map((block) => (
              <TimeBlockRow
                key={block.key}
                block={block}
                locations={locations}
                timedOnly
                showMissing={showMissing}
                onChange={(updated) => edit(setBlocks)(blocks.map((b) => (b.key === block.key ? updated : b)))}
                onRemove={() => edit(setBlocks)(blocks.filter((b) => b.key !== block.key))}
              />
            ))}
            <div className="cat-day__add">
              <button type="button" className="btn btn--outline" onClick={() => add('work', '09:00', '18:00')}>{__('Add work', 'minpin')}</button>
              <button type="button" className="btn btn--outline" onClick={() => add('break', '13:00', '14:00')}>{__('Add break', 'minpin')}</button>
            </div>
          </>
        )}

        {error && <p className="field__error" role="alert">{error}</p>}
        {affected && (
          <div className="cat-affected" role="alert">
            <p className="cat-affected__title">
              <IconAlertTriangle size={16} />
              <span>{sprintf(/* translators: %d: number of visits. */ _n('%d booked visit is outside the working time', '%d booked visits are outside the working time', affected.total, 'minpin'), affected.total)}</span>
            </p>
            <p className="cat-note">{__('They will not be cancelled. Move them or tell the customers yourself.', 'minpin')}</p>
            <ul className="cat-affected__list">
              {affected.visits.map((v, i) => {
                const when = `${formatWhenPrimary(v.start_gmt, zone, locale)}, ${formatSiteTime(v.start_gmt, zone)}`;
                return (
                  <li key={i}>
                    {v.booking_id !== null
                      ? <Link to={{ module: 'bookings', view: 'detail', entityId: v.booking_id, params: {} }}>{when}</Link>
                      : <span className="cat-strong">{when}</span>}
                    <span className="cat-dates__what">{[v.customer, v.service, everyone ? v.employee : null].filter(Boolean).join(' · ')}</span>
                  </li>
                );
              })}
            </ul>
            {affected.total > affected.visits.length && (
              <p className="cat-note">{sprintf(/* translators: %d: how many more. */ __('And %d more', 'minpin'), affected.total - affected.visits.length)}</p>
            )}
          </div>
        )}
      </div>
    </Dialog>
  );
}
