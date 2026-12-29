// Who does the service, and what is different for one of them: an own price, duration or number of people.
import React, { useState } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { isEmptyTerms, termsErrors, type OwnTerms } from '@core/catalog/terms';
import { durationLabel } from '@core/catalog/facts';
import { useMoneyFormatter } from '@web/components/ui/MoneyDisplay';
import { useOptionalBootPayload } from '@web/providers/BootProvider';
import { useCurrencySign } from '@web/features/catalog/useCurrencySign';

export interface ServiceTerms {
  price: string;
  duration: number;
  is_group_service: boolean;
  min_capacity: number;
  max_capacity: number;
}

interface Props {
  people: { id: number; name: string }[];
  chosen: number[];
  onChoose: (ids: number[]) => void;
  terms: OwnTerms[];
  onTerms: (terms: OwnTerms[]) => void;
  /** What an empty field means. */
  service: ServiceTerms;
  labelledBy: string;
}

const none = (id: number): OwnTerms => ({ employee_id: id, price: null, duration_minutes: null, min_capacity: null, max_capacity: null });

export function PeopleTerms({ people, chosen, onChoose, terms, onTerms, service, labelledBy }: Props) {
  return (
    <div className="cat-checks field--full" role="group" aria-labelledby={labelledBy}>
      {people.map((person) => (
        <div key={person.id} className="cat-terms">
          <label className="cat-check">
            <input
              type="checkbox"
              checked={chosen.includes(person.id)}
              onChange={(e) => onChoose((e.target as HTMLInputElement).checked ? [...chosen, person.id] : chosen.filter((id) => id !== person.id))}
            />
            <span>{person.name}</span>
          </label>
          {chosen.includes(person.id) && (
            <PersonTerms
              name={person.name}
              own={terms.find((t) => t.employee_id === person.id) ?? none(person.id)}
              service={service}
              onChange={(own) => onTerms([...terms.filter((t) => t.employee_id !== person.id), own])}
            />
          )}
        </div>
      ))}
    </div>
  );
}

function PersonTerms({ name, own, service, onChange }: { name: string; own: OwnTerms; service: ServiceTerms; onChange: (own: OwnTerms) => void }) {
  const [open, setOpen] = useState(false);
  const money = useMoneyFormatter();
  const currency = useOptionalBootPayload()?.settingsSummary.currency ?? 'USD';
  const sign = useCurrencySign();
  const id = `minpin-terms-${own.employee_id}`;
  const errors = termsErrors(own, service);
  const shown = open || Object.keys(errors).length > 0;
  const summary = [
    own.price && !errors.price ? money(own.price, currency) : null,
    own.duration_minutes && !errors.duration_minutes ? durationLabel(own.duration_minutes) : null,
    service.is_group_service && (own.min_capacity ?? own.max_capacity) !== null && !errors.max_capacity
      ? sprintf(/* translators: 1: fewest, 2: most people of a visit. */ __('%1$d–%2$d people', 'minpin'), own.min_capacity ?? service.min_capacity, own.max_capacity ?? service.max_capacity)
      : null,
  ].filter(Boolean).join(' · ');

  const field = (key: 'price' | 'duration_minutes' | 'min_capacity' | 'max_capacity', label: string, placeholder: string, unit?: React.ReactNode, before = false) => (
    <div className="field">
      <label className="field__label" htmlFor={`${id}-${key}`}>{label}</label>
      <div className={unit ? `field__input-wrap${before ? ' field__input-wrap--prefix' : ''}` : undefined}>
        {before && <span className="field__input-prefix" aria-hidden="true">{unit}</span>}
        <input
          id={`${id}-${key}`}
          className={`field__input${errors[key] ? ' field__input--error' : ''}`}
          type={key === 'price' ? 'text' : 'number'}
          inputMode={key === 'price' ? 'decimal' : 'numeric'}
          min={key === 'price' ? undefined : 1}
          placeholder={placeholder}
          value={own[key] ?? ''}
          aria-invalid={errors[key] ? true : undefined}
          aria-describedby={errors[key] ? `${id}-${key}-error` : undefined}
          onInput={(e) => {
            const raw = (e.target as HTMLInputElement).value.trim();
            onChange({ ...own, [key]: raw === '' ? null : key === 'price' ? raw.replace(',', '.') : Number(raw) });
          }}
        />
        {unit && !before && <span className="field__input-suffix">{unit}</span>}
      </div>
      {errors[key] && <span className="field__error" id={`${id}-${key}-error`}>{errors[key]}</span>}
    </div>
  );

  return (
    <div className="cat-terms__own">
      <button
        type="button"
        className="btn btn--ghost cat-terms__toggle"
        aria-expanded={shown}
        aria-controls={id}
        aria-label={`${name}: ${summary || __('Own price or time', 'minpin')}`}
        onClick={() => setOpen(!shown)}
      >
        {summary || __('Own price or time', 'minpin')}
      </button>
      <div id={id} className="cat-terms__fields" hidden={!shown}>
        {field('price', __('Own price', 'minpin'), service.price, sign, true)}
        {field('duration_minutes', __('Own duration', 'minpin'), String(service.duration), __('min', 'minpin'))}
        {service.is_group_service && field('min_capacity', __('Fewest people', 'minpin'), String(service.min_capacity))}
        {service.is_group_service && field('max_capacity', __('Most people', 'minpin'), String(service.max_capacity))}
        <p className="field__help cat-terms__help">{__('An empty field is the same as in the service.', 'minpin')}</p>
        {!isEmptyTerms(own) && (
          <button type="button" className="btn btn--ghost cat-terms__toggle" onClick={() => onChange(none(own.employee_id))}>{__('Same as the service', 'minpin')}</button>
        )}
      </div>
    </div>
  );
}
