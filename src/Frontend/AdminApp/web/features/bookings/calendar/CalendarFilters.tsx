// CalendarFilters.tsx — one Filters button: employee, location, service and status.
import React, { useRef, useState } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { Popover } from '@web/components/overlay/Popover';
import { Button } from '@web/components/ui/Button';
import { IconFilter } from '@web/components/ui/Icons';
import { bookingStatusLabel, bookingStatusTone } from '@web/components/ui/bookingStatusTone';
import { BookingStatusEnum, type BookingStatus } from '@core/schemas/booking.schema';
import { useEmployees } from '@web/features/employees/employee-queries';
import { useLocations } from '@web/features/locations/location-queries';
import { useServices } from '@web/features/services/service-queries';
import { AppliedChips } from '../filters/AppliedChips';
import type { AppliedChipGroup } from '../filters/bookingPresets';
import type { CalendarFilters as Filters } from './useCalendar';

interface Props {
  value: Filters;
  onChange: (patch: Partial<Filters>) => void;
}

const NONE = { employee_id: undefined, location_id: undefined, service_id: undefined, status: undefined };

export function useFilterChoices() {
  const employees = useEmployees({ per_page: 100 }).data?.items ?? [];
  const locations = useLocations({ per_page: 100 }).data?.items ?? [];
  const services = useServices({ per_page: 100 }).data?.items ?? [];
  return [
    { key: 'employee_id' as const, label: __('Employee', 'minpin'), any: __('All employees', 'minpin'), items: employees },
    { key: 'location_id' as const, label: __('Location', 'minpin'), any: __('All locations', 'minpin'), items: locations },
    { key: 'service_id' as const, label: __('Service', 'minpin'), any: __('All services', 'minpin'), items: services },
  ];
}

export function CalendarFilters({ value, onChange }: Props) {
  const [open, setOpen] = useState(false);
  const trigger = useRef<HTMLButtonElement>(null);
  const choices = useFilterChoices();
  const statuses = value.status ?? [];
  const count = choices.filter((c) => value[c.key]).length + statuses.length;
  const toggle = (status: BookingStatus) => {
    const next = statuses.includes(status) ? statuses.filter((s) => s !== status) : [...statuses, status];
    onChange({ status: next.length > 0 ? next : undefined });
  };

  return (
    <>
      <button
        ref={trigger}
        type="button"
        className={`filters-btn${count > 0 ? ' is-on' : ''}`}
        aria-haspopup="dialog"
        aria-expanded={open ? 'true' : 'false'}
        aria-label={count > 0 ? sprintf(/* translators: %d: how many filters are on. */ __('Filters (%d)', 'minpin'), count) : __('Filters', 'minpin')}
        onClick={() => setOpen((v) => !v)}
      >
        <IconFilter size={16} />
        <span className="filters-btn__label">{__('Filters', 'minpin')}</span>
        {count > 0 && <span className="filters-btn__badge" aria-hidden="true">{count}</span>}
      </button>
      <Popover open={open} onClose={() => setOpen(false)} anchorRef={trigger} label={__('Filters', 'minpin')} placement="bottom-end" closeOnFocusOut>
        <div className="cal-filters">
          {choices.map(({ key, label, any, items }) => (
            <label key={key} className="field">
              <span className="field__label">{label}</span>
              <select
                className="bk-select"
                value={value[key] ?? ''}
                onChange={(e) => onChange({ [key]: Number((e.target as HTMLSelectElement).value) || undefined })}
              >
                <option value="">{any}</option>
                {items.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
              </select>
            </label>
          ))}
          <fieldset>
            <legend className="field__label">{__('Status', 'minpin')}</legend>
            {BookingStatusEnum.options.map((status) => (
              <label key={status} className="cal-filters__status">
                <input type="checkbox" checked={statuses.includes(status)} onChange={() => toggle(status)} />
                <i data-tone={bookingStatusTone(status)} />
                {bookingStatusLabel(status)}
              </label>
            ))}
            <p className="cal-note">{__('With none chosen, cancelled, failed, refunded and draft bookings are hidden.', 'minpin')}</p>
          </fieldset>
          <Button variant="outline" size="control" disabled={count === 0} onClick={() => onChange(NONE)}>{__('Clear all', 'minpin')}</Button>
        </div>
      </Popover>
    </>
  );
}

/** What the calendar is narrowed to, under the toolbar. */
export function CalendarChips({ value, onChange }: Props) {
  const choices = useFilterChoices();
  const groups: AppliedChipGroup[] = choices.flatMap(({ key, label, items }) => (value[key]
    ? [{ id: key, keys: [key], keyLabel: label, valueLabel: items.find((i) => i.id === value[key])?.name ?? `#${value[key]}` }]
    : []));
  if (value.status?.length) {
    groups.push({
      id: 'status', keys: ['status'], keyLabel: __('Status', 'minpin'),
      valueLabel: value.status.map((s) => bookingStatusLabel(s as BookingStatus)).join(', '),
    });
  }
  return (
    <AppliedChips
      groups={groups}
      onRemove={(group) => onChange(Object.fromEntries(group.keys.map((key) => [key, undefined])))}
      onClearAll={() => onChange(NONE)}
    />
  );
}
