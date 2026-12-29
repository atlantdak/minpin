import React, { useState } from 'react';
import { __ } from '@wordpress/i18n';
import { useCustomerSearch, useRecentCustomers } from '@/features/customers/useCustomerSearch';
import type { CustomerEntity } from '@core/schemas/customer.schema';
import { shownPhone } from './shownPhone';

interface Props {
  value?: CustomerEntity;
  onSelect: (customer: CustomerEntity) => void;
  onCreateNew: () => void;
}

/**
 * Typeahead / combobox for customer lookup.
 *
 * WAI-ARIA 1.2 combobox pattern:
 * - The <input> carries role="combobox", aria-expanded, aria-controls, aria-autocomplete="list".
 * - The dropdown <ul> carries role="listbox" (separate from the input).
 * - Outer wrapper is a plain div (no ARIA role) — avoids the invalid double-combobox pattern.
 *
 * Shows results when query.length >= 2. Appends a "Create new customer" CTA
 * at the bottom of the dropdown regardless of result count (D13).
 *
 * Keyboard navigation (WAI-ARIA combobox §3.3):
 * - ArrowDown: move active index down (wraps).
 * - ArrowUp: move active index up (wraps).
 * - Enter: select active option (customer or create CTA).
 * - Escape: close dropdown, reset active index.
 * - aria-activedescendant reflects the currently active option id.
 */
export function CustomerTypeahead({ value, onSelect, onCreateNew }: Props) {
  const [query, setQuery] = useState(value?.name ?? '');
  const [open, setOpen] = useState(false);
  const [activeIndex, setActiveIndex] = useState(0);
  const { data, isLoading, isError } = useCustomerSearch(query);

  const recent = useRecentCustomers();

  const showDropdown = open && query.length >= 2;

  // Total options = customer results + create CTA
  const totalOptions = data.length + 1;
  const createCtaIndex = data.length;

  const getActiveId = (): string | undefined => {
    if (!showDropdown) return undefined;
    if (activeIndex === createCtaIndex) return 'customer-opt-create';
    const c = data[activeIndex];
    if (c) return `customer-opt-${c.id}`;
    return undefined;
  };

  const handleKeyDown = (e: React.KeyboardEvent<HTMLInputElement>) => {
    if (!showDropdown) return;

    if (e.key === 'ArrowDown') {
      e.preventDefault();
      setActiveIndex((prev) => (prev + 1) % totalOptions);
    } else if (e.key === 'ArrowUp') {
      e.preventDefault();
      setActiveIndex((prev) => (prev - 1 + totalOptions) % totalOptions);
    } else if (e.key === 'Enter') {
      e.preventDefault();
      if (activeIndex === createCtaIndex) {
        setOpen(false);
        setActiveIndex(0);
        onCreateNew();
      } else {
        const c = data[activeIndex];
        if (c) {
          onSelect(c);
          setQuery(c.name);
          setOpen(false);
          setActiveIndex(0);
        }
      }
    } else if (e.key === 'Escape') {
      e.preventDefault();
      setOpen(false);
      setActiveIndex(0);
    }
  };

  return (
    <div className="minpin-customer-typeahead">
      <input
        role="combobox"
        type="text"
        className="bk-input"
        value={query}
        aria-autocomplete="list"
        aria-expanded={showDropdown}
        aria-controls="customer-typeahead-listbox"
        aria-activedescendant={getActiveId()}
        aria-label={__('Find a customer', 'minpin')}
        placeholder={__('Name, email or phone', 'minpin')}
        onInput={(e) => {
          setQuery((e.target as HTMLInputElement).value);
          setOpen(true);
          setActiveIndex(0);
        }}
        onFocus={() => {
          setOpen(true);
          setActiveIndex(0);
        }}
        onKeyDown={handleKeyDown}
      />
      {/* A failed search (or a reply the schema rejects) is an error, not "no customers" (F41). */}
      {showDropdown && isError && (
        <p role="alert" className="minpin-field-error">
          {__("Couldn't load customers. Try again.", 'minpin')}
        </p>
      )}
      {showDropdown && (
        <ul
          id="customer-typeahead-listbox"
          role="listbox"
          className="minpin-typeahead-list"
        >
          {isLoading && (
            <li role="option" aria-selected={false} aria-disabled="true">
              {__('Loading…', 'minpin')}
            </li>
          )}
          {data.map((c, idx) => (
            <li
              key={c.id}
              id={`customer-opt-${c.id}`}
              role="option"
              aria-selected={value?.id === c.id}
              data-active={activeIndex === idx}
              onClick={() => {
                onSelect(c);
                setQuery(c.name);
                setOpen(false);
                setActiveIndex(0);
              }}
            >
              <span className="minpin-ta-name">{c.name}</span>
              {c.email && <span className="minpin-ta-email">{c.email}</span>}
              {shownPhone(c) && <span className="minpin-ta-phone">{shownPhone(c)}</span>}
            </li>
          ))}
          <li
            id="customer-opt-create"
            role="option"
            aria-selected={false}
            data-active={activeIndex === createCtaIndex}
            className="minpin-ta-create-cta"
            onClick={() => {
              setOpen(false);
              setActiveIndex(0);
              onCreateNew();
            }}
          >
            {__('Create new customer', 'minpin')}
          </li>
        </ul>
      )}
      {!value && !showDropdown && recent.length > 0 && (
        <div className="nb-tiles nb-tiles--under" role="group" aria-label={__('Added last', 'minpin')}>
          {recent.map((c) => (
            <button key={c.id} type="button" className="nb-tile" onClick={() => onSelect(c)}>
              <b>{c.name}</b>
              <small>{shownPhone(c) || c.email || '—'}</small>
            </button>
          ))}
        </div>
      )}
    </div>
  );
}
