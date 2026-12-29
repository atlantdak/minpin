import React, { useState, useEffect, useRef } from 'react';
import { __, sprintf, _x } from '@wordpress/i18n';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { useDirtyNavigation } from '@web/providers/DirtyNavigationContext';
import { useCan } from '@web/capabilities/useCan';
import { useIsScopedViewer } from '@web/capabilities/useScopedViewer';
import { useSetRoute } from '@web/router/RouterProvider';
import { IconChevronRight } from '@web/components/ui/Icons';
import { Avatar } from '@web/components/ui/Avatar';
import { EmptyState } from '@web/components/feedback/EmptyState';
import { LoadError } from '@web/components/feedback/LoadError';
import { ErrorState } from '@web/components/feedback/ErrorState';
import { ConfirmDialog } from '@web/components/feedback/ConfirmDialog';
import { Sk, Skeleton } from '@web/components/feedback/Skeleton';
import { Dialog } from '@web/components/overlay/Dialog';
import { StickyActionBar } from '@web/components/patterns/StickyActionBar';
import { SaveState } from '@web/components/patterns/SaveState';
import { CATALOG_NARROW } from '@web/components/patterns/EntityListView';
import { FormSection } from '@web/components/patterns/FormSection';
import { PageFooter } from '@web/shell/PageFooterSlot';
import { useMediaQuery } from '@web/hooks/useMediaQuery';
import { CopyWeekDialog } from './CopyWeekDialog';
import { DatesSection } from './DatesSection';
import { DayEditor } from './DayEditor';
import { lacksPlace } from './TimeBlockRow';
import { useSchedule, useSaveSchedule, useEmployeesForPicker, useLocationsForPicker } from './schedule-queries';
import {
  createEmptyWeek, entriesToWeekData, weekDataToEntries, DAYS_ORDER, type WeekData, type ScheduleBlock,
} from './schedule-schema';
import { copyToWeekdays, DAY_FULL, dayFacts, toMinutes, weekSummary } from './week';

/** Past this many people the tiles would push the week off the screen: a list takes over. */
const MAX_TILES = 8;

interface Props {
  /** From the address: "Hours" on an employee opens that person. */
  initialEmployeeId?: number | null;
  onEmployeeChange?: (id: number) => void;
}

function WeekSkeleton() {
  return (
    <Skeleton className="cat-form">
      <div className="cat-form__col">
        <div className="form-section cat-week">
          <div className="form-section__hd sk-names"><Sk w={150} h={21} /><Sk w={190} h={14} /></div>
          <div className="form-section__bd">
            <ul className="cat-days">
              {DAYS_ORDER.map((d) => <li key={d}><div className="cat-days__row"><Sk w={72} /><Sk w="60%" /><Sk h={12} /></div></li>)}
            </ul>
          </div>
        </div>
      </div>
      <aside className="cat-form__col"><div className="ov-sk-card"><Sk w={120} h={20} /><Sk h={40} /><Sk h={40} /></div></aside>
    </Skeleton>
  );
}

export function ScheduleEditor({ initialEmployeeId = null, onEmployeeChange }: Props) {
  // A scoped viewer (Appointment Employee) edits only their own schedule, and may keep or drop
  // the locations already on it but never add one (SchedulesController::locationScopeGuard,
  // minpin_schedule_location_out_of_scope).
  // A branch manager also opens the people of their locations: shifts there are theirs to change,
  // the rest of the week is shown as busy time (SchedulesController, BranchSchedule).
  const scoped = useIsScopedViewer();
  const byLocation = useCan('minpin_read_location_bookings');
  const [confirmEmpty, setConfirmEmpty] = useState(false);
  const setRoute = useSetRoute();
  const { addNotice } = useAppNotices();
  const { registerGuard, requestNavigation, setDirty: warnOnUnload } = useDirtyNavigation();
  const narrow = useMediaQuery(CATALOG_NARROW);

  const [picked, setPicked] = useState<number | null>(initialEmployeeId);
  const [weekData, setWeekData] = useState<WeekData>(createEmptyWeek());
  const [dirty, setDirty] = useState(false);
  const [day, setDay] = useState<number>(1);
  const [sheetOpen, setSheetOpen] = useState(false);
  const [asking, setAsking] = useState(false);
  const [copying, setCopying] = useState(false);
  const [showMissing, setShowMissing] = useState(false);
  const answer = useRef<(leave: boolean) => void>(() => {});

  const { data: employeesData, isLoading: loadingEmployees, isError: employeesFailed, error: employeesError, isFetching: fetchingEmployees, refetch: refetchEmployees } = useEmployeesForPicker(scoped);
  const { data: locationsData, isLoading: loadingLocations } = useLocationsForPicker();
  // A draft is opened from its own card, or by the person it belongs to.
  const employees = (employeesData ?? []).filter((e) => e.status !== 'draft' || e.id === initialEmployeeId || e.wp_user_id != null);
  // Someone is always open: the one asked for, else the first (for a scoped viewer, themselves).
  const employee = employees.find((e) => e.id === picked) ?? employees[0] ?? null;
  const employeeId = employee?.id ?? null;
  const { data: scheduleEntries, isLoading: loadingSchedule, isError, refetch } = useSchedule(employeeId);
  const saveSchedule = useSaveSchedule();

  const allLocations = locationsData ?? [];
  // Offered to a scoped viewer: only the locations their saved schedule already has.
  const ownLocationIds = new Set(
    (scheduleEntries ?? []).map((e) => e.location_id).filter((id): id is number => id != null),
  );
  const locations = scoped ? allLocations.filter((l) => ownLocationIds.has(l.id)) : allLocations;
  const colleague = scoped && byLocation && employee !== null && employee.wp_user_id == null;
  const defaultLocationId = locations.length === 1 || (colleague && locations.length > 0) ? locations[0].id : null;

  const reset = () => {
    setWeekData(scheduleEntries ? entriesToWeekData(scheduleEntries) : createEmptyWeek());
    setDirty(false);
    setShowMissing(false);
  };
  useEffect(reset, [scheduleEntries]);

  // Unsaved hours: ask before another person, another page or a closed tab takes them away.
  useEffect(() => {
    warnOnUnload(dirty);
    if (!dirty) return undefined;
    const unregister = registerGuard(() => new Promise<boolean>((resolve) => {
      answer.current = resolve;
      setAsking(true);
    }));
    return () => { unregister(); warnOnUnload(false); };
  }, [dirty, registerGuard, warnOnUnload]);
  const reply = (leave: boolean) => {
    setAsking(false);
    if (leave) setDirty(false);
    answer.current(leave);
  };

  const pickEmployee = (id: number) => {
    if (id === employeeId) return;
    requestNavigation(() => {
      setPicked(id);
      setSheetOpen(false);
      onEmployeeChange?.(id);
    });
  };

  const change = (next: WeekData) => { setWeekData(next); setDirty(true); };

  const handleSave = (emptyConfirmed = false) => {
    if (employeeId == null) return;
    const placeless = DAYS_ORDER.find((d) => weekData[d].some((b) => lacksPlace(b, locations)));
    if (placeless !== undefined) {
      setShowMissing(true);
      setDay(placeless);
      if (narrow) setSheetOpen(true);
      addNotice('error', sprintf(/* translators: %s: day of the week. */ __('%s: choose a location for every shift.', 'minpin'), DAY_FULL[placeless]));
      return;
    }
    const entries = weekDataToEntries(weekData);
    const leaving = colleague && entries.length === 0;
    if (leaving && !emptyConfirmed) {
      setConfirmEmpty(true);
      return;
    }
    setConfirmEmpty(false);
    saveSchedule.mutate(
      { employeeId, entries },
      {
        onSuccess: () => {
          addNotice('success', __('Schedule saved', 'minpin'));
          setDirty(false);
          // They are no longer among the viewer's people: the first one left opens instead.
          if (leaving) setPicked(null);
        },
        onError: (err) => addNotice('error', err.message),
      },
    );
  };

  if (employeesFailed && !employeesData) {
    return <LoadError error={employeesError} onRetry={() => void refetchEmployees()} isRetrying={fetchingEmployees} />;
  }
  if (loadingEmployees) {
    return (
      <div className="sched-editor">
        <Skeleton className="cat-people">
          {[0, 1, 2].map((i) => <div key={i} className="cat-person"><Sk w={36} h={36} className="sk-round" /><Sk w="50%" /></div>)}
        </Skeleton>
        <WeekSkeleton />
      </div>
    );
  }
  if (!employee) {
    return scoped ? (
      <EmptyState
        pose="wave"
        title={__('No schedule yet', 'minpin')}
        description={__('Your account is not linked to an employee. Ask an administrator to link it.', 'minpin')}
      />
    ) : (
      <EmptyState
        pose="wave"
        title={__('No employees yet', 'minpin')}
        description={__('Working hours belong to a person. Add your first employee, then set their week here.', 'minpin')}
        action={{ label: __('Add employee', 'minpin'), onClick: () => setRoute({ module: 'employees', view: 'new', entityId: null, params: {} }) }}
      />
    );
  }

  const facts = DAYS_ORDER.map((d) => ({ d, blocks: weekData[d], ...dayFacts(weekData[d]) }));
  // The strips share one scale: the earliest start to the latest end of the week.
  const working = facts.flatMap((f) => f.blocks).filter((b) => b.type === 'work');
  const from = Math.min(...working.map((b) => toMinutes(b.start_time)), 9 * 60);
  const to = Math.max(...working.map((b) => toMinutes(b.end_time)), 18 * 60);
  const place = (b: ScheduleBlock) => {
    const start = toMinutes(b.start_time);
    const width = Math.max(0, toMinutes(b.end_time) - start);
    return { left: `${((start - from) / (to - from)) * 100}%`, width: `${(width / (to - from)) * 100}%` };
  };
  const placeName = (blocks: ScheduleBlock[]) =>
    [...new Set(blocks.map((b) => allLocations.find((l) => l.id === b.location_id)?.name))].filter(Boolean).join(', ');

  const editor = (
    <DayEditor
      day={day}
      blocks={weekData[day]}
      locations={locations}
      defaultLocationId={defaultLocationId}
      colleague={colleague}
      showMissing={showMissing}
      onBlocksChange={(blocks) => change({ ...weekData, [day]: blocks })}
      onCopyToWeekdays={() => {
        change(copyToWeekdays(weekData, day));
        addNotice('success', sprintf(__('%s copied to Monday–Friday. Save to keep it.', 'minpin'), DAY_FULL[day]));
      }}
    />
  );

  return (
    <div className="sched-editor">
      {employees.length > MAX_TILES ? (
        <div className="sched-picker">
          <div className="field">
            <label className="field__label" htmlFor="minpin-sched-employee">{__('Employee', 'minpin')}</label>
            <select
              id="minpin-sched-employee"
              className="field__select"
              value={String(employeeId)}
              onChange={(e) => pickEmployee(Number((e.target as HTMLSelectElement).value))}
            >
              {employees.map((e) => <option key={e.id} value={String(e.id)}>{e.name}</option>)}
            </select>
          </div>
        </div>
      ) : (
        <div className="cat-people" role="group" aria-label={__('Employee', 'minpin')}>
          {employees.map((e) => (
            <button key={e.id} type="button" className="cat-person" aria-pressed={e.id === employeeId} onClick={() => pickEmployee(e.id)}>
              <span aria-hidden="true"><Avatar name={e.name} src={e.avatar_url} size="md" /></span>
              <span className="cat-person__name">{e.name}</span>
            </button>
          ))}
        </div>
      )}

      {loadingSchedule || loadingLocations ? (
        <WeekSkeleton />
      ) : isError ? (
        <ErrorState title={__('This schedule could not be loaded.', 'minpin')} onRetry={() => void refetch()} />
      ) : (
        <div className="cat-form">
          <div className="cat-form__col">
            <FormSection level={2}
              title={__('Working hours', 'minpin')}
              description={weekSummary(weekData, colleague)}
              className="cat-week"
              headerExtra={!scoped && employees.length > 1 ? (
                <button
                  type="button"
                  className="btn btn--outline"
                  disabled={dirty}
                  title={dirty ? __('Save the schedule first', 'minpin') : undefined}
                  onClick={() => setCopying(true)}
                >
                  {__('Copy to others', 'minpin')}
                </button>
              ) : undefined}
            >
              <ul className="cat-days">
                {facts.map(({ d, blocks, working: works, work, pauses, elsewhere }) => (
                  <li key={d}>
                    <button
                      type="button"
                      className="cat-days__row"
                      aria-pressed={narrow ? undefined : d === day}
                      aria-haspopup={narrow ? 'dialog' : undefined}
                      onClick={() => { setDay(d); if (narrow) setSheetOpen(true); }}
                    >
                      <span className="cat-days__name">{DAY_FULL[d]}</span>
                      <span className="cat-days__hours">
                        <span className={works ? 'cat-strong' : 'text-muted'}>{works ? work.join(', ') : elsewhere.length > 0 ? __('No shift here', 'minpin') : _x('Off', 'a day without work', 'minpin')}</span>
                        {(works || elsewhere.length > 0) && (
                          <span className="cat-lead__sub">{[...pauses, ...elsewhere, works && placeName(blocks)].filter(Boolean).join(' · ')}</span>
                        )}
                      </span>
                      <span className="cat-days__strip" aria-hidden="true">
                        {(works || elsewhere.length > 0) && blocks.filter((b) => b.type !== 'day_off')
                          .sort((a, b) => Number(a.type !== 'work') - Number(b.type !== 'work'))
                          .map((b) => <span key={b.key} className={`cat-bar cat-bar--${b.restricted && b.type === 'work' ? 'elsewhere' : b.type}`} style={place(b)} />)}
                      </span>
                      <IconChevronRight size={16} className="cat-days__go" />
                    </button>
                  </li>
                ))}
              </ul>
            </FormSection>
            <DatesSection
              key={employee.id}
              employee={employee}
              allLocations={allLocations}
              locations={locations}
              defaultLocationId={defaultLocationId}
              forEveryone={!scoped}
              readOnly={colleague}
            />
          </div>
          {!narrow && (
            <aside className="cat-form__col" aria-label={DAY_FULL[day]}>
              <FormSection level={2} title={DAY_FULL[day]} description={employee.name}>{editor}</FormSection>
            </aside>
          )}
        </div>
      )}

      {narrow && (
        <Dialog
          open={sheetOpen}
          onClose={() => setSheetOpen(false)}
          title={DAY_FULL[day]}
          description={employee.name}
          footer={<button type="button" className="btn btn--primary" onClick={() => setSheetOpen(false)}>{__('Done', 'minpin')}</button>}
        >
          {editor}
        </Dialog>
      )}

      {copying && <CopyWeekDialog week={weekData} from={employee} employees={employees} onClose={() => setCopying(false)} />}

      <ConfirmDialog
        isOpen={confirmEmpty}
        title={__('Remove every shift?', 'minpin')}
        message={__('This employee will no longer work at your locations and will leave your list. A manager of all locations or an administrator can add them back.', 'minpin')}
        confirmLabel={__('Remove shifts', 'minpin')}
        destructive
        warning={null}
        onConfirm={() => handleSave(true)}
        onCancel={() => setConfirmEmpty(false)}
      />

      <ConfirmDialog
        isOpen={asking}
        title={__('Discard unsaved hours?', 'minpin')}
        message={sprintf(__('The changes to the schedule of %s are not saved.', 'minpin'), employee.name)}
        warning={null}
        confirmLabel={__('Discard', 'minpin')}
        cancelLabel={__('Keep editing', 'minpin')}
        destructive
        onConfirm={() => reply(true)}
        onCancel={() => reply(false)}
      />

      <PageFooter>
        <StickyActionBar
          dirty={dirty}
          info={<SaveState dirty={dirty} />}
          actions={[
            { id: 'cancel', label: __('Cancel', 'minpin'), variant: 'subtle', onClick: reset, disabled: !dirty || saveSchedule.isPending },
            {
              id: 'save',
              label: saveSchedule.isPending ? __('Saving…', 'minpin') : __('Save schedule', 'minpin'),
              variant: 'primary',
              onClick: () => handleSave(),
              disabled: !dirty || saveSchedule.isPending,
            },
          ]}
        />
      </PageFooter>
    </div>
  );
}
