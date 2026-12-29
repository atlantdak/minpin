// The nearest dates that differ from the usual week, and the way to add, change or remove them.
import React, { useRef, useState } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { Sk, Skeleton } from '@web/components/feedback/Skeleton';
import { FormSection } from '@web/components/patterns/FormSection';
import { ConfirmDialog } from '@web/components/feedback/ConfirmDialog';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { useOptionalBootPayload } from '@web/providers/BootProvider';
import { DatesDialog } from './DatesDialog';
import { datesLabel, EVERYONE, exceptionLabel, useDeleteException, useExceptions, type ScheduleException } from './exceptions';
import type { LocationOption } from './schedule-queries';

/** The nearest ones are enough at a glance; the rest are a click away. */
const SHOWN = 5;

interface Props {
  employee: { id: number; name: string };
  /** Every location, for names. */
  allLocations: LocationOption[];
  /** The ones the viewer may put work at. */
  locations: LocationOption[];
  defaultLocationId: number | null;
  /** May close the business or a location. */
  forEveryone: boolean;
  /** A colleague of a branch manager: their dates are only read. */
  readOnly: boolean;
}

export function DatesSection({ employee, allLocations, locations, defaultLocationId, forEveryone, readOnly }: Props) {
  const locale = useOptionalBootPayload()?.env.localeBcp47 ?? 'en-US';
  const { addNotice } = useAppNotices();
  const { data, isLoading, isError, refetch } = useExceptions(employee.id);
  const remove = useDeleteException();
  const [all, setAll] = useState(false);
  const [editing, setEditing] = useState<ScheduleException | 'new' | null>(null);
  const [removing, setRemoving] = useState<ScheduleException | null>(null);
  const addButton = useRef<HTMLButtonElement>(null);

  const list = data ?? [];
  const shown = all ? list : list.slice(0, SHOWN);
  const editable = (e: ScheduleException) => e.id !== null && (e.employee_id === EVERYONE ? forEveryone : !readOnly);

  const confirmRemove = () => {
    if (!removing) return;
    remove.mutate(removing, {
      onSuccess: () => { addNotice('success', __('The usual week applies on these dates again.', 'minpin')); setRemoving(null); addButton.current?.focus(); },
      onError: (err) => { addNotice('error', err.message); setRemoving(null); },
    });
  };

  return (
    <FormSection
      level={2}
      title={__('Days off and special hours', 'minpin')}
      description={__('Dates that differ from the usual week', 'minpin')}
      headerExtra={readOnly ? undefined : (
        <button ref={addButton} type="button" className="btn btn--outline" onClick={() => setEditing('new')}>{__('Add dates', 'minpin')}</button>
      )}
    >
      {isLoading ? (
        <Skeleton label={__('Loading dates', 'minpin')} className="field--full cat-dates-sk"><Sk w="40%" /><Sk w="60%" /></Skeleton>
      ) : isError ? (
        <p className="cat-note field--full" role="alert">
          {__('The dates could not be loaded.', 'minpin')}{' '}
          <button type="button" className="btn btn--ghost" onClick={() => void refetch()}>{__('Try again', 'minpin')}</button>
        </p>
      ) : list.length === 0 ? (
        <p className="cat-note field--full">{__('No days off or special hours ahead.', 'minpin')}</p>
      ) : (
        <ul className="cat-dates field--full">
          {shown.map((e) => {
            const dates = datesLabel(e.start_date, e.end_date, locale);
            return (
              <li key={`${e.employee_id}-${e.location_id}-${e.start_date}-${e.end_date}`} className="cat-dates__row">
                <span className="cat-dates__text">
                  <span className="cat-strong">{dates}</span>
                  <span className="cat-dates__what">{exceptionLabel(e, allLocations)}</span>
                </span>
                {editable(e) && (
                  <span className="cat-dates__act">
                    <button type="button" className="btn btn--ghost" aria-label={`${__('Edit', 'minpin')}: ${dates}`} onClick={() => setEditing(e)}>{__('Edit', 'minpin')}</button>
                    <button type="button" className="btn btn--ghost" aria-label={`${__('Remove', 'minpin')}: ${dates}`} onClick={() => setRemoving(e)}>{__('Remove', 'minpin')}</button>
                  </span>
                )}
              </li>
            );
          })}
        </ul>
      )}
      {list.length > SHOWN && (
        <div className="field--full">
          <button type="button" className="btn btn--ghost" aria-expanded={all} onClick={() => setAll(!all)}>
            {all ? __('Show fewer', 'minpin') : sprintf(/* translators: %d: how many. */ __('Show all (%d)', 'minpin'), list.length)}
          </button>
        </div>
      )}

      {editing !== null && (
        <DatesDialog
          initial={editing === 'new' ? null : editing}
          employee={employee}
          allLocations={allLocations}
          locations={locations}
          defaultLocationId={defaultLocationId}
          forEveryone={forEveryone}
          onClose={() => setEditing(null)}
        />
      )}
      <ConfirmDialog
        isOpen={removing !== null}
        title={__('Remove these dates?', 'minpin')}
        message={removing ? `${datesLabel(removing.start_date, removing.end_date, locale)}: ${exceptionLabel(removing, allLocations)}. ${__('The usual week will apply again.', 'minpin')}` : ''}
        warning={null}
        confirmLabel={__('Remove', 'minpin')}
        destructive
        onConfirm={confirmRemove}
        onCancel={() => setRemoving(null)}
      />
    </FormSection>
  );
}
