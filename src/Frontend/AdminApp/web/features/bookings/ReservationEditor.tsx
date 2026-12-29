// src/Frontend/AdminApp/web/features/bookings/ReservationEditor.tsx
//
// One reservation of the booking page, added or changed (Bookings round 2, Task 1). A new reservation
// starts with every field empty and nothing is ever chosen for the admin, even when a list has one
// option. The editor owns only the draft: BookingReservations sends it and hands back the error.
//
// Wall times are in the row's time zone (its own `timezone`, else the site zone, spec F52). A picked
// free time carries its instants (start_gmt/end_gmt); a typed time or another zone drops them, and the
// caller converts the wall time when it writes (withReservationGmt).

import React, { useCallback, useEffect, useId, useRef, useState } from 'react';
import type { ReservationDraft, ReservationEntity } from '@core/schemas/booking.schema';
import { PICKABLE } from '@core/queries/pickable';
import { termsFor } from '@core/catalog/terms';
import type { ServiceEntity } from '@core/schemas/services.schema';
import { useServices } from '@web/features/services/service-queries';
import { useLocations } from '@web/features/locations/location-queries';
import { useAvailability, type AvailabilitySlot } from '@/features/bookings/availability-queries';
import { reservationTimeZone } from '@/features/bookings/reservationDraftToDto';
import {
  employeesAtLocation,
  locationsForEmployee,
  useEmployeeLocations,
  worksAt,
} from '@/features/bookings/employee-locations';
import { useBookableEmployees, useBookableServices } from './hooks/useBookableEmployees';
import { fitPeople, PeopleField, peopleRange, peopleText, visitPrice } from './PeopleField';
import { AvailabilityPicker } from './AvailabilityPicker';
import { Combobox } from '@web/components/ui/Combobox';
import { Button } from '@web/components/ui/Button';
import { useMoneyFormatter } from '@web/components/ui/MoneyDisplay';
import { IconAlertCircle, IconGlobe } from '@web/components/ui/Icons';
import { formatMinutes, reservationMinutes } from './bookingRowFormat';
import { COMMON_TIMEZONES, slotWallTime } from './reservationFormat';
import { __, sprintf } from '@wordpress/i18n';
import { wallClock } from '@core/time/siteClock';

/** What the editor hands over: a reservation draft plus its time zone and, for a picked free time, its instants. */
export type ReservationEditorDraft = ReservationDraft & {
  timezone: string;
  start_gmt?: string;
  end_gmt?: string;
};

export interface ReservationEditorProps {
  mode: 'new' | 'edit';
  /** The booking the visit belongs to: its own time counts as free. */
  bookingId?: number;
  /** edit: the saved reservation; new: undefined (every field starts empty). */
  initial?: ReservationEntity;
  /** booking.currency, for service prices. */
  currency: string;
  siteTimeZone: string;
  saving: boolean;
  /** Message from the last failed save, shown inside the editor (role="alert"). */
  error: string | null;
  onCancel: () => void;
  /** A complete draft: service, date, start/end time, timezone; employee/location when the service has any. */
  onSave: (draft: ReservationEditorDraft) => void;
  /** Reports whether the draft differs from how the editor opened (navigation guard). */
  onDirtyChange?: (dirty: boolean) => void;
}

interface Fields {
  /** 0 = none chosen. */
  service_id: number;
  employee_id: number | null;
  location_id: number | null;
  date: string;
  start_time: string;
  end_time: string;
  timezone: string;
  capacity: number;
  start_gmt?: string;
  end_gmt?: string;
}

/** The fields whose difference makes a change (the instants follow date, time and zone). */
const COMPARED: ReadonlyArray<keyof Fields> = [
  'service_id', 'employee_id', 'location_id', 'date', 'start_time', 'end_time', 'timezone', 'capacity',
];

const NO_SERVICES: ServiceEntity[] = [];
const NO_TIME = { start_time: '', end_time: '', start_gmt: undefined, end_gmt: undefined };

function hhmm(time: string | null | undefined): string {
  return (time ?? '').slice(0, 5);
}

function openingFields(initial: ReservationEntity | undefined, siteTimeZone: string): Fields {
  if (!initial) {
    return { service_id: 0, employee_id: null, location_id: null, date: '', ...NO_TIME, timezone: reservationTimeZone({}, siteTimeZone), capacity: 1 };
  }
  return {
    service_id: initial.service_id,
    employee_id: initial.employee_id ?? null,
    location_id: initial.location_id ?? null,
    date: initial.date,
    start_time: hhmm(initial.start_time),
    end_time: hhmm(initial.end_time),
    // The zone its times are shown in: a reservation without its own zone starts in the site zone, and
    // BookingReservations compares against the same value, so an untouched slot keeps its instants.
    timezone: reservationTimeZone(initial, siteTimeZone),
    capacity: initial.capacity,
    start_gmt: initial.start_gmt,
    end_gmt: initial.end_gmt,
  };
}

function sameFields(a: Fields, b: Fields): boolean {
  return COMPARED.every((key) => a[key] === b[key]);
}

/** "HH:MM" plus minutes, on a 24-hour clock. */
function addMinutes(time: string, minutes: number): string {
  const m = /^(\d{2}):(\d{2})/.exec(time);
  if (!m) return '';
  const total = (((Number(m[1]) * 60 + Number(m[2]) + minutes) % 1440) + 1440) % 1440;
  return `${String(Math.floor(total / 60)).padStart(2, '0')}:${String(total % 60).padStart(2, '0')}`;
}

/** The free-times hint, naming only what is still missing. */
function missingHint(service: boolean, employee: boolean, date: boolean): string {
  if (service) {
    return date
      ? __('Choose a service, an employee and a date to see free times.', 'minpin')
      : __('Choose a service and an employee to see free times.', 'minpin');
  }
  if (employee) {
    return date
      ? __('Choose an employee and a date to see free times.', 'minpin')
      : __('Choose an employee to see free times.', 'minpin');
  }
  return __('Choose a date to see free times.', 'minpin');
}

interface NamedItem {
  id: number;
  name: string;
}

function sameNamedItems(a: ReadonlyArray<NamedItem>, b: ReadonlyArray<NamedItem>): boolean {
  return a.length === b.length && a.every((item, index) => item.id === b[index].id && item.name === b[index].name);
}

/**
 * Loads the employees of one service and reports them. useEmployees has no `enabled` option, so the
 * editor mounts this only once a service is chosen — no request for the unfiltered employee list.
 */
function ServiceEmployees({ serviceId, onLoaded }: { serviceId: number; onLoaded: (serviceId: number, items: NamedItem[]) => void }) {
  const { items } = useBookableEmployees(serviceId);
  useEffect(() => {
    if (items) onLoaded(serviceId, items.map((e) => ({ id: e.id, name: e.name })));
  }, [serviceId, items, onLoaded]);
  return null;
}

export function ReservationEditor({
  mode,
  bookingId,
  initial,
  currency,
  siteTimeZone,
  saving,
  error,
  onCancel,
  onSave,
  onDirtyChange,
}: ReservationEditorProps) {
  const isNew = mode === 'new';
  const titleId = useId();
  const timeLabelId = useId();
  const money = useMoneyFormatter();

  const [opening] = useState(() => openingFields(isNew ? undefined : initial, siteTimeZone));
  const [fields, setFields] = useState<Fields>(opening);
  const [timeMode, setTimeMode] = useState<'slots' | 'manual'>('slots');
  const [zonePickerOpen, setZonePickerOpen] = useState(false);

  const changed = !sameFields(fields, opening);
  const onDirtyChangeRef = useRef(onDirtyChange);
  onDirtyChangeRef.current = onDirtyChange;
  useEffect(() => {
    onDirtyChangeRef.current?.(changed);
  }, [changed]);

  // A save error describes the draft that was submitted: once the admin changes the draft, it goes.
  const [submittedFields, setSubmittedFields] = useState<Fields>(fields);
  const shownError = error && sameFields(fields, submittedFields) ? error : null;

  // ── Lists ────────────────────────────────────────────────────────────────
  const { data: servicesPage } = useServices(PICKABLE);
  const services = useBookableServices(servicesPage?.items ?? NO_SERVICES);
  const service = fields.service_id > 0 ? services.find((s) => s.id === fields.service_id) : undefined;
  const fromInitial = (key: 'service_id' | 'employee_id' | 'location_id') =>
    initial !== undefined && !isNew && fields[key] !== null && fields[key] === initial[key];

  const [serviceEmployees, setServiceEmployees] = useState<{ serviceId: number; items: NamedItem[] } | null>(null);
  const reportEmployees = useCallback((serviceId: number, items: NamedItem[]) => {
    setServiceEmployees((current) => (
      current && current.serviceId === serviceId && sameNamedItems(current.items, items) ? current : { serviceId, items }
    ));
  }, []);
  const employeesKnown = fields.service_id > 0 && serviceEmployees?.serviceId === fields.service_id;
  const serviceEmployeeList = employeesKnown && serviceEmployees ? serviceEmployees.items : [];

  const { data: locationsPage } = useLocations(PICKABLE);
  const serviceLocationIds = service?.locations ?? [];
  const serviceLocationList = fields.service_id > 0
    ? (locationsPage?.items ?? []).filter((l) => serviceLocationIds.length === 0 || serviceLocationIds.includes(l.id))
    : [];
  const locationsKnown = fields.service_id > 0 && locationsPage !== undefined;

  // Mutual narrowing by schedule: only the locations the chosen employee works at, and only the
  // employees who work at the chosen location (same rule as the public booking form).
  const { data: employeeLocations } = useEmployeeLocations();
  const employees = employeesAtLocation(serviceEmployeeList, employeeLocations, fields.location_id);
  const locations = locationsForEmployee(serviceLocationList, employeeLocations, fields.employee_id);

  // A saved reservation keeps its own choice visible even when a list no longer offers it.
  const serviceOptions = services.map((s) => ({ id: s.id, label: `${s.name} · ${formatMinutes(s.duration_minutes)} · ${money(s.price, currency)}` }));
  if (fromInitial('service_id') && !service && initial) {
    serviceOptions.unshift({ id: initial.service_id, label: initial.service_name || `#${initial.service_id}` });
  }
  const employeeOptions = employees.map((e) => ({ id: e.id, label: e.name }));
  if (fromInitial('employee_id') && initial?.employee_id && !employees.some((e) => e.id === initial.employee_id)) {
    employeeOptions.unshift({ id: initial.employee_id, label: initial.employee_name || `#${initial.employee_id}` });
  }
  const locationOptions = locations.map((l) => ({ id: l.id, label: l.name }));
  if (fromInitial('location_id') && initial?.location_id && !locations.some((l) => l.id === initial.location_id)) {
    locationOptions.unshift({ id: initial.location_id, label: initial.location_name || `#${initial.location_id}` });
  }

  // An employee (and a location) is required once the service is known to have one; while its list
  // is still loading it counts as required, so an incomplete draft can never slip through.
  // Decided on the service's own lists, before the cross-narrowing: an empty narrowed list means
  // "pick the other field differently", never "this reservation needs no employee".
  const needsEmployee = fields.service_id > 0 && (!employeesKnown || serviceEmployeeList.length > 0);
  const needsLocation = fields.service_id > 0 && (!locationsKnown || serviceLocationList.length > 0);

  const zone = reservationTimeZone(fields, siteTimeZone);
  const siteZone = reservationTimeZone({}, siteTimeZone);
  const terms = service && termsFor(service, fields.employee_id);
  const duration = terms?.duration_minutes
    ?? (fromInitial('service_id') && initial ? reservationMinutes(initial) : null);

  const missService = fields.service_id === 0;
  const missEmployee = missService || (needsEmployee && fields.employee_id === null);
  const missDate = fields.date === '';
  const canShowTimes = !missService && !missEmployee && !missDate;

  const availability = useAvailability({
    service_id: canShowTimes ? fields.service_id : 0,
    employee_id: fields.employee_id ?? undefined,
    location_id: fields.location_id ?? undefined,
    date: fields.date,
    capacity: fields.capacity,
    exclude_booking_id: isNew ? undefined : bookingId,
  });

  const complete = fields.service_id > 0
    && (!needsEmployee || fields.employee_id !== null)
    && (!needsLocation || fields.location_id !== null)
    && fields.date !== ''
    && fields.start_time !== ''
    && fields.end_time !== '';
  const canSave = complete && (isNew || changed);

  // ── Changes ──────────────────────────────────────────────────────────────
  const update = (patch: Partial<Fields>) => setFields((current) => ({ ...current, ...patch }));
  const toId = (value: string): number | null => (value === '' ? null : Number(value));

  const pickSlot = (slot: AvailabilitySlot) => {
    const start = slotWallTime(slot.start_gmt, zone);
    update({
      date: start.date,
      start_time: start.time,
      end_time: slotWallTime(slot.end_gmt, zone).time,
      start_gmt: slot.start_gmt,
      end_gmt: slot.end_gmt,
    });
  };

  const typeStart = (value: string) => {
    update({
      start_time: value,
      end_time: value !== '' && duration !== null ? addMinutes(value, duration) : '',
      start_gmt: undefined,
      end_gmt: undefined,
    });
  };

  const submit = () => {
    if (!canSave || saving) return;
    setSubmittedFields(fields);
    onSave({
      service_id: fields.service_id,
      employee_id: fields.employee_id,
      location_id: fields.location_id,
      date: fields.date,
      start_time: fields.start_time,
      end_time: fields.end_time,
      timezone: fields.timezone,
      capacity: fields.capacity,
      start_gmt: fields.start_gmt,
      end_gmt: fields.end_gmt,
    });
  };

  // ── Time block ───────────────────────────────────────────────────────────
  let timeBody: React.ReactNode;
  if (!canShowTimes) {
    timeBody = <p className="res-editor__empty">{missingHint(missService, missEmployee, missDate)}</p>;
  } else if (timeMode === 'manual') {
    const minutes = reservationMinutes(fields) ?? duration;
    timeBody = (
      <div className="res-editor__manual">
        <label className="field">
          <span className="field__label">{__('Starts at', 'minpin')}</span>
          <input
            type="time"
            step={300}
            className="bk-input"
            value={fields.start_time}
            onChange={(e) => typeStart((e.target as HTMLInputElement).value)}
          />
        </label>
        {minutes !== null && (
          <p className="res-editor__ends">
            {fields.start_time !== '' && fields.end_time !== ''
              ? sprintf(__('Ends at %1$s · %2$s', 'minpin'), wallClock(fields.end_time), formatMinutes(minutes))
              : sprintf(__('Lasts %s', 'minpin'), formatMinutes(minutes))}
          </p>
        )}
      </div>
    );
  } else if (availability.isLoading) {
    timeBody = <p className="res-editor__empty" role="status">{__('Loading free times…', 'minpin')}</p>;
  } else if (availability.isError) {
    timeBody = <p className="res-editor__empty">{__('Free times could not be loaded. Enter the time manually.', 'minpin')}</p>;
  } else if (!availability.data?.slots?.length) {
    timeBody = <p className="res-editor__empty">{__('No free times on this day. Pick another date or enter the time manually.', 'minpin')}</p>;
  } else {
    timeBody = (
      <AvailabilityPicker
        slots={availability.data.slots}
        selectedSlot={fields.start_gmt}
        timeZone={zone}
        onSelect={pickSlot}
      />
    );
  }

  // The site zone leads the list, so a site outside the common zones can always go back to it.
  const zoneItems = [siteZone, ...COMMON_TIMEZONES.map((tz) => tz.id)]
    .filter((tz, index, all) => all.indexOf(tz) === index)
    .map((tz) => ({ id: tz, label: tz }));

  const summaryName = service?.name
    ?? (fromInitial('service_id') && initial ? initial.service_name || `#${initial.service_id}` : null);

  const primaryLabel = saving
    ? (isNew ? __('Adding…', 'minpin') : __('Saving…', 'minpin'))
    : (isNew ? __('Add visit', 'minpin') : __('Save changes', 'minpin'));

  return (
    <div className="res-editor" role="region" aria-labelledby={titleId} data-testid="reservation-editor">
      <div className="res-editor__hd">
        <h3 id={titleId} className="res-editor__title">
          {isNew ? __('New visit', 'minpin') : __('Edit visit', 'minpin')}
        </h3>
        <p className="res-editor__hint">
          {isNew
            ? __('Nothing is added until you press “Add visit”.', 'minpin')
            : __('Changes are saved when you press “Save changes”.', 'minpin')}
        </p>
      </div>

      {fields.service_id > 0 && (
        <ServiceEmployees key={fields.service_id} serviceId={fields.service_id} onLoaded={reportEmployees} />
      )}

      <fieldset className="res-editor__body" disabled={saving}>
        <div className="res-editor__grid">
          <label className="field">
            <span className="field__label">{__('Service', 'minpin')}</span>
            <select
              className="bk-select"
              value={fields.service_id > 0 ? String(fields.service_id) : ''}
              onChange={(e) => {
                const serviceId = Number((e.target as HTMLSelectElement).value) || 0;
                update({
                  service_id: serviceId,
                  employee_id: null,
                  location_id: null,
                  capacity: peopleRange(services.find((s) => s.id === serviceId)).min,
                  ...NO_TIME,
                });
              }}
            >
              <option value="">{__('Choose a service', 'minpin')}</option>
              {serviceOptions.map((o) => <option key={o.id} value={o.id}>{o.label}</option>)}
            </select>
          </label>

          <label className="field">
            <span className="field__label">{__('Employee', 'minpin')}</span>
            <select
              className="bk-select"
              value={fields.employee_id !== null ? String(fields.employee_id) : ''}
              disabled={missService || (employeesKnown && employeeOptions.length === 0)}
              onChange={(e) => {
                const employeeId = toId((e.target as HTMLSelectElement).value);
                update({
                  employee_id: employeeId,
                  capacity: fitPeople(service, fields.capacity, employeeId),
                  ...(worksAt(employeeLocations, employeeId, fields.location_id) ? {} : { location_id: null }),
                  ...NO_TIME,
                });
              }}
            >
              <option value="">
                {missService
                  ? __('Choose a service first', 'minpin')
                  : employeesKnown && serviceEmployeeList.length === 0
                    ? __('No employees for this service', 'minpin')
                    : employeesKnown && employeeOptions.length === 0
                      ? __('No employees work at this location', 'minpin')
                      : __('Choose an employee', 'minpin')}
              </option>
              {employeeOptions.map((o) => <option key={o.id} value={o.id}>{o.label}</option>)}
            </select>
          </label>

          <label className="field">
            <span className="field__label">{__('Location', 'minpin')}</span>
            <select
              className="bk-select"
              value={fields.location_id !== null ? String(fields.location_id) : ''}
              disabled={missService || (locationsKnown && locationOptions.length === 0)}
              onChange={(e) => {
                const locationId = toId((e.target as HTMLSelectElement).value);
                update({
                  location_id: locationId,
                  ...(worksAt(employeeLocations, fields.employee_id, locationId) ? {} : { employee_id: null }),
                  ...NO_TIME,
                });
              }}
            >
              <option value="">
                {missService
                  ? __('Choose a service first', 'minpin')
                  : locationsKnown && serviceLocationList.length === 0
                    ? __('No locations for this service', 'minpin')
                    : locationsKnown && locationOptions.length === 0
                      ? __('This employee works at none of them', 'minpin')
                      : __('Choose a location', 'minpin')}
              </option>
              {locationOptions.map((o) => <option key={o.id} value={o.id}>{o.label}</option>)}
            </select>
          </label>

          <label className="field">
            <span className="field__label">{__('Date', 'minpin')}</span>
            <input
              type="date"
              className="bk-input"
              value={fields.date}
              onChange={(e) => update({ date: (e.target as HTMLInputElement).value, ...NO_TIME })}
            />
          </label>

          <PeopleField service={service} employeeId={fields.employee_id} value={fields.capacity} onChange={(capacity) => update({ capacity })} />
        </div>

        <div className="res-editor__time" role="group" aria-labelledby={timeLabelId}>
          <div className="res-editor__time-hd">
            <span id={timeLabelId} className="field__label">{__('Time', 'minpin')}</span>
            <div className="res-editor__seg" role="group" aria-label={__('How to choose the time', 'minpin')}>
              <button type="button" aria-pressed={timeMode === 'slots' ? 'true' : 'false'} onClick={() => setTimeMode('slots')}>
                {__('Free times', 'minpin')}
              </button>
              <button type="button" aria-pressed={timeMode === 'manual' ? 'true' : 'false'} onClick={() => setTimeMode('manual')}>
                {__('Enter manually', 'minpin')}
              </button>
            </div>
          </div>

          {timeBody}

          <div
            className="res-editor__tz"
            onKeyDown={(e) => { if (e.key === 'Escape' && zonePickerOpen) setZonePickerOpen(false); }}
          >
            <IconGlobe size={14} />
            {zonePickerOpen ? (
              <>
                <Combobox
                  items={zoneItems}
                  ariaLabel={__('Time zone', 'minpin')}
                  placeholder={__('Search time zones…', 'minpin')}
                  onSelect={(item) => {
                    // The shown wall times now mean another zone: the picked time and its instants go.
                    update({ timezone: item.id, ...NO_TIME });
                    setZonePickerOpen(false);
                  }}
                />
                <button
                  type="button"
                  className="res-editor__link"
                  aria-label={__('Cancel time zone change', 'minpin')}
                  onClick={() => setZonePickerOpen(false)}
                >
                  {__('Cancel', 'minpin')}
                </button>
              </>
            ) : (
              <>
                <span>
                  {zone === siteZone
                    ? sprintf(__('Times in %s, the site time zone.', 'minpin'), zone)
                    : sprintf(__('Times in %s.', 'minpin'), zone)}
                </span>
                <button
                  type="button"
                  className="res-editor__link"
                  aria-label={__('Change time zone', 'minpin')}
                  onClick={() => setZonePickerOpen(true)}
                >
                  {__('Change', 'minpin')}
                </button>
              </>
            )}
          </div>
        </div>
      </fieldset>

      {shownError && (
        <div className="res-editor__err" role="alert">
          <IconAlertCircle size={16} />
          <span>{shownError}</span>
        </div>
      )}

      <div className="res-editor__ft">
        <span className="res-editor__sum">
          {service && terms ? (
            <>{service.name} · {formatMinutes(terms.duration_minutes)} · {fields.capacity > 1 && <>{peopleText(fields.capacity)} · </>}<b>{money(visitPrice(service, fields.capacity, fields.employee_id), currency)}</b></>
          ) : summaryName ?? __('Nothing chosen yet', 'minpin')}
        </span>
        <div className="res-editor__btns">
          <Button variant="outline" className="res-editor__btn" onClick={onCancel} disabled={saving}>
            {__('Cancel', 'minpin')}
          </Button>
          <Button
            variant="primary"
            className="res-editor__btn"
            loading={saving}
            disabled={!canSave}
            onClick={submit}
          >
            {primaryLabel}
          </Button>
        </div>
      </div>
    </div>
  );
}
