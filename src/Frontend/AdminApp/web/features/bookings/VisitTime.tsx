// VisitTime.tsx — who does the visit, where and when. Mounted once a service is chosen.
//
// Only people who do the service and only free times are offered; the week comes in one request.
// Nothing is chosen for the admin, except a location when the service and the employee leave exactly
// one: that is a fact, not a choice, and it is named on the screen.
// Wall times are in the visit's time zone (its own, else the site's). A picked free time carries its
// instants; a typed time or another zone drops them, and reservationDraftToDto converts on save.
import React, { useEffect, useId, useRef, useState } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import type { ReservationDraft } from '@core/schemas/booking.schema';
import type { ServiceEntity } from '@core/schemas/services.schema';
import { PICKABLE } from '@core/queries/pickable';
import { ownTerms, termsFor } from '@core/catalog/terms';
import { useMoneyFormatter } from '@web/components/ui/MoneyDisplay';
import { formatMinutes } from './bookingRowFormat';
import { useLocations } from '@web/features/locations/location-queries';
import { useAvailability, type AvailabilitySlot } from '@/features/bookings/availability-queries';
import { employeesAtLocation, locationsForEmployee, useEmployeeLocations } from '@/features/bookings/employee-locations';
import { reservationTimeZone } from '@/features/bookings/reservationDraftToDto';
import { Sk, SkTiles, Skeleton } from '@web/components/feedback/Skeleton';
import { Combobox } from '@web/components/ui/Combobox';
import { IconChevronRight, IconGlobe, IconMapPin } from '@web/components/ui/Icons';
import { useBookableEmployees } from './hooks/useBookableEmployees';
import { fitPeople, PeopleField, visitPrice } from './PeopleField';
import { AvailabilityPicker } from './AvailabilityPicker';
import { siteToday } from './filters/bookingDateRange';
import { COMMON_TIMEZONES, slotWallTime } from './reservationFormat';
import { addMinutes, dayNames, daysFrom, freeSlotsByDay, hasStarted } from './visitWeek';

export type VisitDraft = ReservationDraft & { timezone?: string; start_gmt?: string; end_gmt?: string };

/** A place in the calendar: the day, and the time and the person when they are known. */
export interface VisitWish { date: string; time?: string; employeeId?: number }

export const NO_TIME = { start_time: '', end_time: '', start_gmt: undefined, end_gmt: undefined };

interface Props {
  draft: VisitDraft;
  service?: ServiceEntity;
  siteTimeZone: string;
  locale: string;
  wish?: VisitWish;
  onChange: (patch: Partial<VisitDraft>) => void;
}

export function VisitTime({ draft, service, siteTimeZone, locale, wish, onChange }: Props) {
  const ids = useId();
  const money = useMoneyFormatter();
  const [exactOpen, setExactOpen] = useState(false);
  const [zoneOpen, setZoneOpen] = useState(false);

  const { items: allEmployees, outOfReach } = useBookableEmployees(draft.service_id);
  const { data: locationsPage } = useLocations(PICKABLE);
  const { data: employeeLocations } = useEmployeeLocations();

  const serviceLocations = service?.locations ?? [];
  const allLocations = locationsPage?.items.filter((l) => serviceLocations.length === 0 || serviceLocations.includes(l.id));
  const locations = locationsForEmployee(allLocations ?? [], employeeLocations, draft.employee_id);
  // Until a location is a choice of its own, it must not narrow the people.
  const employees = employeesAtLocation(allEmployees ?? [], employeeLocations, locations.length > 1 ? draft.location_id : null);

  const listsKnown = allEmployees !== undefined && allLocations !== undefined;
  const needsEmployee = !listsKnown || outOfReach || (allEmployees.length > 0 && !draft.employee_id);
  const only = listsKnown && !needsEmployee && locations.length === 1 ? locations[0] : null;
  const needsLocation = !needsEmployee && locations.length > 1 && !draft.location_id;

  useEffect(() => {
    if (only && draft.location_id !== only.id) onChange({ location_id: only.id, location_name: only.name });
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [only?.id, draft.location_id]);

  /** The person, with the people they take and what the visit costs with them. */
  const chosen = ({ id, name }: { id: number; name: string }): Partial<VisitDraft> => {
    if (!service) return { employee_id: id, employee_name: name };
    const capacity = fitPeople(service, draft.capacity, id);
    return { employee_id: id, employee_name: name, capacity, price: visitPrice(service, capacity, id) };
  };

  const wishedPerson = wish?.employeeId ? allEmployees?.find((e) => e.id === wish.employeeId) : undefined;
  useEffect(() => {
    // Once, on a visit nobody has touched yet.
    if (!wish || !allEmployees || draft.employee_id || draft.date) return;
    onChange({ date: wish.date, ...(wishedPerson ? { ...chosen(wishedPerson) } : {}) });
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [allEmployees]);

  const zone = reservationTimeZone(draft, siteTimeZone);
  const siteZone = reservationTimeZone({}, siteTimeZone);
  const today = siteToday(zone, new Date());
  const days = daysFrom(today);
  const after = daysFrom(today, days.length + 1)[days.length];
  const ready = !needsEmployee && !needsLocation && (only === null || draft.location_id === only.id);
  const where = {
    service_id: ready ? draft.service_id : 0,
    employee_id: draft.employee_id ?? undefined,
    location_id: draft.location_id ?? undefined,
    capacity: draft.capacity,
  };
  const week = useAvailability({ ...where, from: today, to: after });
  const byDay = freeSlotsByDay(week.data?.slots ?? [], zone);
  const ahead = (d: string) => byDay.get(d)?.some((slot) => !hasStarted(slot)) ?? false;
  const day = draft.date || days.find(ahead) || days.find((d) => byDay.has(d)) || today;
  const inWeek = days.includes(day);
  const other = useAvailability({ ...where, service_id: ready && !inWeek ? draft.service_id : 0, date: day });
  const times = inWeek ? week : other;
  const slots = (inWeek ? byDay : freeSlotsByDay(other.data?.slots ?? [], zone)).get(day) ?? [];

  const pick = (slot: AvailabilitySlot) => {
    const start = slotWallTime(slot.start_gmt, zone);
    onChange({
      date: start.date,
      start_time: start.time,
      end_time: slotWallTime(slot.end_gmt, zone).time,
      start_gmt: slot.start_gmt,
      end_gmt: slot.end_gmt,
    });
  };
  // The wished time waits until the person and the place are settled, then is offered once for them:
  // as the free time it is, else among the exact fields.
  const offeredTo = useRef('');
  const wishedTime = wish?.date === draft.date ? wish.time : undefined;
  useEffect(() => {
    const to = `${draft.employee_id}|${draft.location_id}`;
    if (!wishedTime || !service || !ready || !times.data || draft.start_time !== '' || offeredTo.current === to) return;
    offeredTo.current = to;
    const slot = slots.find((s) => slotWallTime(s.start_gmt, zone).time === wishedTime);
    if (slot) pick(slot);
    else {
      typeStart(wishedTime);
      setExactOpen(true);
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [wishedTime, service, ready, times.data, draft.employee_id, draft.location_id]);

  const typeStart = (value: string) => onChange({
    ...NO_TIME,
    date: day,
    start_time: value,
    end_time: service ? addMinutes(value, termsFor(service, draft.employee_id).duration_minutes) : draft.end_time,
  });

  const zones = [siteZone, ...COMMON_TIMEZONES.map((tz) => tz.id)]
    .filter((tz, index, all) => all.indexOf(tz) === index)
    .map((tz) => ({ id: tz, label: tz }));

  const names = (employeeId: number) => locationsForEmployee(allLocations ?? [], employeeLocations, employeeId)
    .map((l) => l.name).join(', ');

  /** Said only of a person whose price or duration differs from the service. */
  const own = (employeeId: number) => {
    if (!service || !ownTerms(service, employeeId)) return '';
    const terms = termsFor(service, employeeId);
    return `${formatMinutes(terms.duration_minutes)}, ${money(terms.price, draft.currency ?? 'USD')}`;
  };

  let free: React.ReactNode;
  if (times.isLoading) {
    free = (
      <Skeleton label={__('Loading free times…', 'minpin')} className="nb-slots-sk">
        {Array.from({ length: 12 }, (_, i) => <Sk key={i} h="var(--ctl-md)" />)}
      </Skeleton>
    );
  } else if (times.isError) free = <p className="nb-note" role="alert">{__('Free times could not be loaded. Enter the exact time below.', 'minpin')}</p>;
  else if (slots.length === 0) free = <p className="nb-note">{__('No free time on this day. Pick another day or enter the exact time.', 'minpin')}</p>;
  else free = <AvailabilityPicker slots={slots} selectedSlot={draft.start_gmt} timeZone={zone} onSelect={pick} />;

  return (
    <div className="nb-time">
      <PeopleField
        service={service}
        employeeId={draft.employee_id}
        value={draft.capacity}
        onChange={(capacity) => onChange({ capacity, ...(service ? { price: visitPrice(service, capacity, draft.employee_id) } : {}), ...NO_TIME })}
      />
      {listsKnown && allEmployees.length === 0 && (
        <p className="nb-note">
          {outOfReach
            ? __('You can book only yourself or people of your branch, and none of them do this service.', 'minpin')
            : __('No employees do this service. You can still enter the exact time.', 'minpin')}
        </p>
      )}
      {!listsKnown && <Skeleton label={__('Loading employees…', 'minpin')}><SkTiles count={3} /></Skeleton>}
      {allEmployees && allEmployees.length > 0 && (
        <div className="nb-tiles" role="group" aria-label={__('Employee', 'minpin')}>
          {employees.map((e) => (
            <button
              key={e.id}
              type="button"
              className="nb-tile"
              aria-pressed={draft.employee_id === e.id ? 'true' : 'false'}
              onClick={() => onChange({ ...chosen(e), location_id: undefined, location_name: undefined, ...NO_TIME })}
            >
              <b>{e.name}</b>
              {names(e.id) !== '' && <small>{names(e.id)}</small>}
              {own(e.id) !== '' && <small>{own(e.id)}</small>}
            </button>
          ))}
        </div>
      )}
      {wish?.employeeId && allEmployees && !wishedPerson && !draft.employee_id && (
        <p className="nb-note">{__('The person you chose in the calendar doesn’t do this service.', 'minpin')}</p>
      )}
      {wishedTime !== undefined && draft.start_time === wishedTime && !draft.start_gmt && (
        <p className="nb-note" role="status">{sprintf(/* translators: %s: time. */ __('%s is not among the free times. Pick another one or check the exact time below.', 'minpin'), wishedTime)}</p>
      )}
      {!needsEmployee && locations.length > 1 && (
        <div className="nb-tiles" role="group" aria-label={__('Location', 'minpin')}>
          {locations.map((l) => (
            <button
              key={l.id}
              type="button"
              className="nb-tile nb-tile--row"
              aria-pressed={draft.location_id === l.id ? 'true' : 'false'}
              onClick={() => onChange({ location_id: l.id, location_name: l.name, ...NO_TIME })}
            >
              <IconMapPin size={16} />
              <b>{l.name}</b>
            </button>
          ))}
        </div>
      )}
      {needsEmployee && listsKnown && !outOfReach && <p className="nb-note">{__('Pick an employee to see free times.', 'minpin')}</p>}
      {needsLocation && <p className="nb-note">{__('Pick a location to see free times.', 'minpin')}</p>}

      {ready && (
        <>
          <div className="nb-tiles nb-tiles--days" role="group" aria-label={__('Day', 'minpin')}>
            {days.map((d) => {
              const label = dayNames(d, locale);
              const none = week.data !== undefined && !ahead(d);
              const noneWord = byDay.has(d) ? __('only past hours', 'minpin') : __('no free time', 'minpin');
              return (
                <button
                  key={d}
                  type="button"
                  className="nb-tile"
                  data-empty={none ? 'true' : undefined}
                  aria-pressed={d === day ? 'true' : 'false'}
                  onClick={() => onChange({ date: d, ...NO_TIME })}
                >
                  <b>{d === today ? __('Today', 'minpin') : label.weekday}</b>
                  <small>{label.date}{none ? `, ${noneWord}` : ''}</small>
                </button>
              );
            })}
          </div>
          {!inWeek && <p className="nb-note">{sprintf(__('Free times on %s', 'minpin'), dayNames(day, locale).date)}</p>}
          {free}

          <button
            type="button"
            className="nb-more"
            aria-expanded={exactOpen ? 'true' : 'false'}
            aria-controls={`${ids}-exact`}
            onClick={() => setExactOpen((v) => !v)}
          >
            <IconChevronRight size={16} />
            {__('Another date or exact time', 'minpin')}
          </button>
          <div id={`${ids}-exact`} className="nb-exact" hidden={!exactOpen}>
            <label className="field">
              <span className="field__label">{__('Date', 'minpin')}</span>
              <input
                type="date"
                className="bk-input"
                value={draft.date}
                onChange={(e) => onChange({ date: (e.target as HTMLInputElement).value, ...NO_TIME })}
              />
            </label>
            <label className="field">
              <span className="field__label">{__('Starts at', 'minpin')}</span>
              <input
                type="time"
                step={300}
                className="bk-input"
                value={draft.start_time}
                onChange={(e) => typeStart((e.target as HTMLInputElement).value)}
              />
            </label>
            <label className="field">
              <span className="field__label">{__('Ends at', 'minpin')}</span>
              <input
                type="time"
                step={300}
                className="bk-input"
                value={draft.end_time}
                onChange={(e) => onChange({ ...NO_TIME, date: day, start_time: draft.start_time, end_time: (e.target as HTMLInputElement).value })}
              />
            </label>
            <div className="nb-zone" onKeyDown={(e) => { if (e.key === 'Escape') setZoneOpen(false); }}>
              <IconGlobe size={16} />
              {zoneOpen ? (
                <Combobox
                  items={zones}
                  ariaLabel={__('Time zone', 'minpin')}
                  placeholder={__('Search time zones…', 'minpin')}
                  onSelect={(item) => {
                    // The shown times now mean another zone: the chosen one goes.
                    onChange({ timezone: item.id, ...NO_TIME });
                    setZoneOpen(false);
                  }}
                />
              ) : (
                <span>
                  {zone === siteZone
                    ? sprintf(__('Times in %s, the site time zone.', 'minpin'), zone)
                    : sprintf(__('Times in %s.', 'minpin'), zone)}
                </span>
              )}
              <button
                type="button"
                className="nb-link"
                aria-label={zoneOpen ? __('Cancel time zone change', 'minpin') : __('Change time zone', 'minpin')}
                onClick={() => setZoneOpen((v) => !v)}
              >
                {zoneOpen ? __('Cancel', 'minpin') : __('Change', 'minpin')}
              </button>
            </div>
          </div>
        </>
      )}
      {only && !draft.employee_id && (
        <p className="nb-note nb-note--place"><IconMapPin size={16} />{only.name}</p>
      )}
    </div>
  );
}
