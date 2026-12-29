// src/Frontend/AdminApp/web/features/bookings/filters/FiltersPanel.tsx
//
// Round 2 Task 5: the ONE filters panel's fields + footer — Visit date,
// Status, Payment, Employee | Location | Service, Amount — shared verbatim by
// FiltersControl's desktop popover and phone bottom sheet (`variant` only
// changes the chrome around the same fields, so the two surfaces can never
// disagree on what a filter means). Replaces FiltersPopoverFields,
// StatusMultiSelect's status list and BookingsFilterSheet's own Status
// section — Status now lives here too, inside the one panel.
import React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { IconCheck } from '@web/components/ui/Icons';
import { useEmployees } from '@web/features/employees/employee-queries';
import { useLocations } from '@web/features/locations/location-queries';
import { useServices } from '@web/features/services/service-queries';
import { useOptionalBootPayload } from '@web/providers/BootProvider';
import {
  BOOKING_STATUS_META,
  type BookingOriginFilter,
  type BookingStatus,
  type PaymentFilterStatus,
} from '@core/schemas/booking.schema';
import { ORIGIN_LABELS } from '../bookingCancellation';
import { countFilterValues } from './bookingPresets';
import type { BookingFilterParams } from '../descriptor';
import type { BookingWhen } from './bookingDateRange';

export interface FiltersPanelProps {
  value: BookingFilterParams;
  onChange: (patch: Partial<BookingFilterParams>) => void;
  onClearAll: () => void;
  resultCount: number | null;
  totalCount: number | null;
  variant: 'popover' | 'sheet';
  /**
   * variant="popover" only — the panel's own container ref, so
   * FiltersControl can move focus into it (the checked Visit-date radio,
   * else the first focusable control) once the popover opens.
   */
  panelRef?: React.RefObject<HTMLDivElement>;
}

const VISIT_DATE_OPTIONS: Array<{ value: BookingWhen; label: string }> = [
  { value: 'upcoming', label: __('Upcoming', 'minpin') },
  { value: 'today',    label: __('Today', 'minpin') },
  { value: 'tomorrow', label: __('Tomorrow', 'minpin') },
  { value: 'next7',    label: __('Next 7 days', 'minpin') },
  { value: 'past',     label: __('Already passed', 'minpin') },
];

// The brief pins this display order verbatim — not BOOKING_STATUS_META's own
// declaration order (family-grouped): Pending, Confirmed, On Hold, Completed,
// No Show, Cancelled, Refunded, Failed, Draft.
const STATUS_ORDER: BookingStatus[] = [
  'pending', 'confirmed', 'on-hold', 'completed', 'no-show', 'cancelled', 'refunded', 'failed', 'draft',
];

const PAYMENT_STATUSES: Array<{ value: PaymentFilterStatus; label: string }> = [
  { value: 'unpaid',             label: __('Unpaid', 'minpin') },
  { value: 'partial',            label: __('Partially paid', 'minpin') },
  { value: 'paid',               label: __('Paid', 'minpin') },
  { value: 'partially_refunded', label: __('Partially refunded', 'minpin') },
  { value: 'refunded',           label: __('Refunded', 'minpin') },
];

const AMOUNT_RE = /^\d+(\.\d{1,2})?$/;

function toList<T>(value: T | T[] | undefined): T[] {
  if (value === undefined) return [];
  return Array.isArray(value) ? value : [value];
}

interface SectionHeadProps {
  id: string;
  title: string;
  hint?: string;
  onClear?: () => void;
}

function SectionHead({ id, title, hint, onClear }: SectionHeadProps) {
  return (
    <div className="filters-panel__head">
      <h4 id={id} className="filters-panel__title">{title}</h4>
      {hint && <span className="filters-panel__hint">{hint}</span>}
      {onClear && (
        <button type="button" className="filters-panel__clear" onClick={onClear}>
          {__('Clear', 'minpin')}
        </button>
      )}
    </div>
  );
}

export function FiltersPanel({ value, onChange, onClearAll, resultCount, totalCount, variant, panelRef }: FiltersPanelProps) {
  // Visit date's "Custom range" is the active chip right after it is clicked
  // (before a date is typed) — local UI state, not carried by the URL. Once
  // either date is actually set, `hasCustomDates` alone would already say
  // "custom", but the local flag covers the gap before that.
  const [customRangeActive, setCustomRangeActive] = React.useState(false);

  // Amount: the typed text stays in local state so an in-progress value like
  // "10." (not yet a valid decimal) is never lost; it re-syncs from the URL
  // value only when that changes from outside this input (e.g. Clear all).
  const [minText, setMinText] = React.useState(value.min_total ?? '');
  const [maxText, setMaxText] = React.useState(value.max_total ?? '');
  React.useEffect(() => { setMinText(value.min_total ?? ''); }, [value.min_total]);
  React.useEffect(() => { setMaxText(value.max_total ?? ''); }, [value.max_total]);

  const boot = useOptionalBootPayload();
  const currencySymbol = boot?.settingsSummary.currencySymbol ?? '';

  const employeesQuery = useEmployees({ per_page: 100 });
  const locationsQuery = useLocations({ per_page: 100 });
  // The one filtered by stays in the list, whatever became of it.
  const offered = <T extends { id: number; status_enum: string }>(items: T[] | undefined, chosen: number | undefined) =>
    (items ?? []).filter((item) => item.status_enum === 'published' || item.id === chosen);
  const employees = offered(employeesQuery.data?.items, value.employee_id);
  const locations = offered(locationsQuery.data?.items, value.location_id);
  const services = offered(useServices({ per_page: 100 }).data?.items, value.service_id);

  // ─── Visit date ───────────────────────────────────────────────────────────

  const hasCustomDates = Boolean(value.slot_from || value.slot_to);
  const activeVisit: BookingWhen | 'custom' | 'any' =
    value.when ?? (hasCustomDates || customRangeActive ? 'custom' : 'any');
  const visitSet = activeVisit !== 'any';

  function clearVisitDate(): void {
    setCustomRangeActive(false);
    onChange({ when: undefined, slot_from: undefined, slot_to: undefined });
  }

  function selectRelativeWhen(when: BookingWhen): void {
    setCustomRangeActive(false);
    onChange({ when, slot_from: undefined, slot_to: undefined });
  }

  function selectCustomRange(): void {
    setCustomRangeActive(true);
    onChange({ when: undefined });
  }

  // ─── Status / Payment (multi-toggle) ───────────────────────────────────────

  const statusList = toList(value.status);
  const paymentList = toList(value.payment_status);
  const originList = toList(value.origin);

  function toggleStatus(status: BookingStatus): void {
    const next = statusList.includes(status)
      ? statusList.filter((s) => s !== status)
      : [...statusList, status];
    onChange({ status: next.length ? next : undefined });
  }

  function togglePayment(status: PaymentFilterStatus): void {
    const next = paymentList.includes(status)
      ? paymentList.filter((s) => s !== status)
      : [...paymentList, status];
    onChange({ payment_status: next.length ? next : undefined });
  }

  function toggleOrigin(origin: BookingOriginFilter): void {
    const next = originList.includes(origin)
      ? originList.filter((o) => o !== origin)
      : [...originList, origin];
    onChange({ origin: next.length ? next : undefined });
  }

  // ─── Amount ────────────────────────────────────────────────────────────────

  function handleAmount(field: 'min_total' | 'max_total', raw: string): void {
    if (field === 'min_total') setMinText(raw); else setMaxText(raw);
    if (raw === '') {
      onChange({ [field]: undefined });
      return;
    }
    if (AMOUNT_RE.test(raw)) onChange({ [field]: raw });
  }

  const amountSet = Boolean(value.min_total || value.max_total);

  function clearAmount(): void {
    // Reset the local text directly rather than relying solely on the
    // value-prop effect above: when the field held an uncommitted invalid
    // value (e.g. "abc", never written to `value`), `value.min_total` is
    // already undefined and the effect's dependency never changes, so it
    // would never fire and "abc" would stay on screen.
    setMinText('');
    setMaxText('');
    onChange({ min_total: undefined, max_total: undefined });
  }

  // ─── Footer (popover only — the phone sheet's footer is FiltersControl's
  // Dialog `footer` prop instead, with its own "Show N bookings" label) ──────
  // Same source as the trigger's badge (countFilterValues) — a hand-picked
  // subset here previously disagreed with the badge on filters this panel
  // doesn't itself render (e.g. coupon_code from a hand-edited URL).

  const anySet = countFilterValues(value) > 0;

  const body = (
    <div className="filters-panel__body">
      {/* Visit date */}
      <section className="filters-panel__section">
        <SectionHead
          id="filters-panel-when"
          title={__('Visit date', 'minpin')}
          hint={__('one period', 'minpin')}
          onClear={visitSet ? clearVisitDate : undefined}
        />
        <div className="filters-panel__chips" role="radiogroup" aria-labelledby="filters-panel-when">
          <button
            type="button"
            role="radio"
            aria-checked={activeVisit === 'any'}
            className="filters-panel__chip"
            onClick={clearVisitDate}
          >
            {__('Any date', 'minpin')}
          </button>
          {VISIT_DATE_OPTIONS.map((opt) => (
            <button
              key={opt.value}
              type="button"
              role="radio"
              aria-checked={activeVisit === opt.value}
              className="filters-panel__chip"
              onClick={() => selectRelativeWhen(opt.value)}
            >
              {opt.label}
            </button>
          ))}
          <button
            type="button"
            role="radio"
            aria-checked={activeVisit === 'custom'}
            className="filters-panel__chip"
            onClick={selectCustomRange}
          >
            {__('Custom range', 'minpin')}
          </button>
        </div>
        {activeVisit === 'custom' && (
          <div className="filters-panel__range">
            <label className="field">
              <span className="field__label">{__('From', 'minpin')}</span>
              <input
                type="date"
                className="field__input"
                value={value.slot_from ?? ''}
                onChange={(e) => onChange({ slot_from: (e.target as HTMLInputElement).value || undefined })}
              />
            </label>
            <label className="field">
              <span className="field__label">{__('To', 'minpin')}</span>
              <input
                type="date"
                className="field__input"
                value={value.slot_to ?? ''}
                onChange={(e) => onChange({ slot_to: (e.target as HTMLInputElement).value || undefined })}
              />
            </label>
          </div>
        )}
      </section>

      {/* Status */}
      <section className="filters-panel__section">
        <SectionHead
          id="filters-panel-status"
          title={__('Status', 'minpin')}
          hint={statusList.length > 0 ? sprintf(__('%d selected', 'minpin'), statusList.length) : __('any number', 'minpin')}
          onClear={statusList.length > 0 ? () => onChange({ status: undefined }) : undefined}
        />
        <div className="filters-panel__chips" role="group" aria-labelledby="filters-panel-status">
          {STATUS_ORDER.map((status) => {
            const active = statusList.includes(status);
            return (
              <button
                key={status}
                type="button"
                aria-pressed={active}
                className="filters-panel__chip"
                onClick={() => toggleStatus(status)}
              >
                {active && <IconCheck size={14} aria-hidden={true} />}
                {BOOKING_STATUS_META[status].label}
              </button>
            );
          })}
        </div>
      </section>

      {/* Payment */}
      <section className="filters-panel__section">
        <SectionHead
          id="filters-panel-payment"
          title={__('Payment', 'minpin')}
          hint={paymentList.length > 0 ? sprintf(__('%d selected', 'minpin'), paymentList.length) : __('any number', 'minpin')}
          onClear={paymentList.length > 0 ? () => onChange({ payment_status: undefined }) : undefined}
        />
        <div className="filters-panel__chips" role="group" aria-labelledby="filters-panel-payment">
          {PAYMENT_STATUSES.map((ps) => {
            const active = paymentList.includes(ps.value);
            return (
              <button
                key={ps.value}
                type="button"
                aria-pressed={active}
                className="filters-panel__chip"
                onClick={() => togglePayment(ps.value)}
              >
                {active && <IconCheck size={14} aria-hidden={true} />}
                {ps.label}
              </button>
            );
          })}
        </div>
      </section>

      {/* Source */}
      <section className="filters-panel__section">
        <SectionHead
          id="filters-panel-origin"
          title={__('Source', 'minpin')}
          hint={originList.length > 0 ? sprintf(__('%d selected', 'minpin'), originList.length) : __('any number', 'minpin')}
          onClear={originList.length > 0 ? () => onChange({ origin: undefined }) : undefined}
        />
        <div className="filters-panel__chips" role="group" aria-labelledby="filters-panel-origin">
          {(Object.keys(ORIGIN_LABELS) as BookingOriginFilter[]).map((origin) => {
            const active = originList.includes(origin);
            return (
              <button
                key={origin}
                type="button"
                aria-pressed={active}
                className="filters-panel__chip"
                onClick={() => toggleOrigin(origin)}
              >
                {active && <IconCheck size={14} aria-hidden={true} />}
                {ORIGIN_LABELS[origin]}
              </button>
            );
          })}
        </div>
      </section>

      {/* Employee | Location | Service — one column in the sheet */}
      <section className={`filters-panel__section filters-panel__two${variant === 'sheet' ? ' filters-panel__two--stack' : ''}`}>
        <label className="field">
          <span className="field__label">{__('Employee', 'minpin')}</span>
          <select
            className="field__select"
            value={value.employee_id ?? ''}
            onChange={(e) => {
              const v = (e.target as HTMLSelectElement).value;
              onChange({ employee_id: v ? Number(v) : undefined });
            }}
          >
            <option value="">{__('Any employee', 'minpin')}</option>
            {employees.map((emp) => (
              <option key={emp.id} value={emp.id}>{emp.name}</option>
            ))}
          </select>
        </label>
        <label className="field">
          <span className="field__label">{__('Location', 'minpin')}</span>
          <select
            className="field__select"
            value={value.location_id ?? ''}
            onChange={(e) => {
              const v = (e.target as HTMLSelectElement).value;
              onChange({ location_id: v ? Number(v) : undefined });
            }}
          >
            <option value="">{__('Any location', 'minpin')}</option>
            {locations.map((loc) => (
              <option key={loc.id} value={loc.id}>{loc.name}</option>
            ))}
          </select>
        </label>
        <label className="field">
          <span className="field__label">{__('Service', 'minpin')}</span>
          <select
            className="field__select"
            value={value.service_id ?? ''}
            onChange={(e) => {
              const v = (e.target as HTMLSelectElement).value;
              onChange({ service_id: v ? Number(v) : undefined });
            }}
          >
            <option value="">{__('Any service', 'minpin')}</option>
            {services.map((service) => (
              <option key={service.id} value={service.id}>{service.name}</option>
            ))}
          </select>
        </label>
      </section>

      {/* Amount */}
      <section className="filters-panel__section">
        <SectionHead
          id="filters-panel-amount"
          title={__('Amount', 'minpin')}
          onClear={amountSet ? clearAmount : undefined}
        />
        <div className="filters-panel__range">
          <label className="field">
            <span className="field__label">{__('From', 'minpin')}</span>
            <div className={`field__input-wrap${currencySymbol !== '' ? ' field__input-wrap--prefix' : ''}`}>
              {currencySymbol !== '' && <span className="field__input-prefix">{currencySymbol}</span>}
              <input
                type="text"
                inputMode="decimal"
                className="field__input"
                placeholder="0"
                value={minText}
                onChange={(e) => handleAmount('min_total', (e.target as HTMLInputElement).value)}
                aria-label={__('Min amount', 'minpin')}
              />
            </div>
          </label>
          <label className="field">
            <span className="field__label">{__('To', 'minpin')}</span>
            <div className={`field__input-wrap${currencySymbol !== '' ? ' field__input-wrap--prefix' : ''}`}>
              {currencySymbol !== '' && <span className="field__input-prefix">{currencySymbol}</span>}
              <input
                type="text"
                inputMode="decimal"
                className="field__input"
                placeholder={__('Any', 'minpin')}
                value={maxText}
                onChange={(e) => handleAmount('max_total', (e.target as HTMLInputElement).value)}
                aria-label={__('Max amount', 'minpin')}
              />
            </div>
          </label>
        </div>
      </section>
    </div>
  );

  if (variant === 'sheet') {
    return body;
  }

  return (
    <div ref={panelRef} role="dialog" aria-label={__('Filters', 'minpin')} className="filters-panel filters-panel--popover">
      {body}
      <div className="filters-panel__footer">
        <button
          type="button"
          className="filters-panel__footer-clear"
          disabled={!anySet}
          onClick={onClearAll}
        >
          {__('Clear all', 'minpin')}
        </button>
        {resultCount !== null && totalCount !== null && (
          <span className="filters-panel__footer-count">
            {sprintf(__('%1$d of %2$d bookings · applies as you choose', 'minpin'), resultCount, totalCount)}
          </span>
        )}
      </div>
    </div>
  );
}
