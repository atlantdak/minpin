// PeopleField.tsx — how many people come to one visit, for a service that takes several.
import React, { useId } from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import type { ServiceEntity } from '@core/schemas/services.schema';
import { ownTerms, termsFor } from '@core/catalog/terms';
import { centsToAmount, moneyToCents } from '@core/format/money';

type GroupRules = Pick<ServiceEntity, 'capacity_mode' | 'min_capacity' | 'max_capacity' | 'multiply_price' | 'price' | 'duration_minutes' | 'quantity_label' | 'employees' | 'employee_overrides'>;

/**
 * What the service allows. A service that is not for groups takes one person whatever its old limits say.
 * An employee may have limits of their own; while nobody is chosen, whatever any of them takes is possible.
 */
export function peopleRange(service: GroupRules | undefined, employeeId?: number | null): { min: number; max: number } {
  if (service?.capacity_mode !== 'group') return { min: 1, max: 1 };
  const people = employeeId || !service.employees?.length ? [employeeId] : service.employees;
  const limits = people.map((id) => {
    const own = id ? ownTerms(service, id) : undefined;
    return { min: own?.min_capacity ?? service.min_capacity, max: own?.max_capacity ?? service.max_capacity };
  });
  return { min: Math.min(...limits.map((l) => l.min)), max: Math.max(...limits.map((l) => l.max)) };
}

/** The same number of people, or the nearest one this employee takes. */
export function fitPeople(service: GroupRules | undefined, people: number, employeeId?: number | null): number {
  const { min, max } = peopleRange(service, employeeId);
  return Math.min(Math.max(people, min), max);
}

/** The price of a visit to this employee: for each person, or one for the whole group. */
export function visitPrice(service: GroupRules, people: number, employeeId?: number | null): string {
  const { price } = termsFor(service, employeeId);
  return service.capacity_mode === 'group' && service.multiply_price ? centsToAmount(moneyToCents(price) * people) : price;
}

export function peopleText(people: number): string {
  return sprintf(/* translators: %d: number of people. */ _n('%d person', '%d people', people, 'minpin'), people);
}

interface Props {
  service: GroupRules | undefined;
  employeeId?: number | null;
  value: number;
  onChange: (people: number) => void;
}

/** Nothing to ask when the service takes one person; a visit saved with more still shows its number. */
export function PeopleField({ service, employeeId, value, onChange }: Props) {
  const id = useId();
  const { min, max } = peopleRange(service, employeeId);
  if (max <= 1 && value <= 1) return null;
  return (
    <div className="field">
      <label className="field__label" htmlFor={id}>{service?.quantity_label || __('Number of people', 'minpin')}</label>
      <input
        id={id}
        type="number"
        inputMode="numeric"
        className="bk-input"
        min={min}
        max={max}
        step={1}
        value={value}
        aria-describedby={`${id}-help`}
        aria-invalid={value < min || value > max ? 'true' : undefined}
        onInput={(e) => {
          const people = Number((e.target as HTMLInputElement).value);
          if (Number.isInteger(people) && people > 0) onChange(people);
        }}
        // An emptied field shows the number that is still in force.
        onBlur={(e) => { (e.target as HTMLInputElement).value = String(value); }}
      />
      {service && <p id={`${id}-help`} className="field__help">
        {sprintf(/* translators: 1, 2: the fewest and the most people a service takes. */ __('From %1$d to %2$d', 'minpin'), min, max)}
      </p>}
    </div>
  );
}
