// TypedCustomerFields.tsx — the customer step for a viewer without the customer list (an employee, a
// branch manager): the name and contacts go to the server together with the booking.
import React, { useId } from 'react';
import { __ } from '@wordpress/i18n';
import type { TypedCustomer } from './typedCustomer';

interface Props {
  value: TypedCustomer;
  onChange: (value: TypedCustomer) => void;
}

export function TypedCustomerFields({ value, onChange }: Props) {
  const id = useId();
  const field = (key: keyof TypedCustomer, label: string, type: 'text' | 'email' | 'tel', required = false) => (
    <div className="field">
      <label className="field__label" htmlFor={`${id}-${key}`}>{label}</label>
      <input
        id={`${id}-${key}`}
        type={type}
        className="bk-input"
        // Someone else's details: the browser must not offer the admin's own.
        autoComplete="off"
        required={required}
        value={value[key]}
        onInput={(e) => onChange({ ...value, [key]: (e.target as HTMLInputElement).value })}
      />
    </div>
  );
  return (
    <div className="nb-fields" role="group" aria-label={__('Customer details', 'minpin')}>
      {field('first_name', __('First name', 'minpin'), 'text', true)}
      {field('last_name', __('Last name', 'minpin'), 'text')}
      {field('email', __('Email', 'minpin'), 'email')}
      {field('phone', __('Phone', 'minpin'), 'tel')}
      <p className="nb-note nb-fields__note">{__('Add an email or a phone.', 'minpin')}</p>
    </div>
  );
}
