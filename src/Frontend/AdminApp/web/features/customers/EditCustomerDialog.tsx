import React, { useState } from 'react';
import { __ } from '@wordpress/i18n';
import { Dialog } from '@web/components/overlay/Dialog';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { useRestClient } from '@web/providers/RestClientProvider';
import { useUpdateCustomer } from '@core/queries/useCustomers';
import type { CustomerEntity } from '@core/schemas/customers.schema';
import { shownPhone } from './shownPhone';

interface Props {
  customer: CustomerEntity;
  onClose: () => void;
  /** Contacts are edited only by someone who can read them: a field that was never shown is never sent. */
  canEditContacts: boolean;
}

const NAMES = [
  ['first_name', __('First name', 'minpin'), 'text'],
  ['last_name', __('Last name', 'minpin'), 'text'],
] as const;
const CONTACTS = [
  ['email', __('Email', 'minpin'), 'email'],
  ['phone', __('Phone', 'minpin'), 'tel'],
] as const;

/** Mounted while open, so it always starts from the saved values. */
export function EditCustomerDialog({ customer, onClose, canEditContacts }: Props) {
  const update = useUpdateCustomer(useRestClient());
  const { addNotice } = useAppNotices();
  const fields = canEditContacts ? [...NAMES, ...CONTACTS] : NAMES;
  const [values, setValues] = useState<Record<string, string>>(
    () => Object.fromEntries(fields.map(([key]) => [key, (key === 'phone' ? shownPhone(customer) : customer[key]) ?? ''])),
  );
  const [error, setError] = useState('');

  const save = (e: { preventDefault: () => void }) => {
    e.preventDefault();
    // An emptied contact is no contact: the server stores '' as it is sent.
    const data = Object.fromEntries(Object.entries(values).map(([key, v]) =>
      [key, v.trim() || (key === 'email' || key === 'phone' ? null : '')]));
    if (!data.first_name && !data.last_name) {
      setError(__('Enter a first or last name.', 'minpin'));
      return;
    }
    update.mutate({ id: customer.id, data }, {
      onSuccess: () => { addNotice('success', __('Customer saved', 'minpin')); onClose(); },
      onError: (err) => setError(err.message),
    });
  };

  return (
    <Dialog
      open
      onClose={onClose}
      title={__('Edit customer', 'minpin')}
      footer={(
        <>
          <button type="button" className="btn btn--outline" onClick={onClose}>{__('Cancel', 'minpin')}</button>
          <button type="submit" form="minpin-edit-customer" className="btn btn--primary" disabled={update.isPending}>
            {update.isPending ? __('Saving…', 'minpin') : __('Save customer', 'minpin')}
          </button>
        </>
      )}
    >
      <form id="minpin-edit-customer" className="cat-day" onSubmit={save} noValidate>
        {error && <p role="alert" className="field__error">{error}</p>}
        {fields.map(([key, label, type]) => (
          <div className="field" key={key}>
            <label className="field__label" htmlFor={`minpin-customer-${key}`}>{label}</label>
            <input
              id={`minpin-customer-${key}`}
              className="field__input"
              type={type}
              autoComplete="off"
              value={values[key] ?? ''}
              onChange={(e) => {
                const { value } = e.target as HTMLInputElement;
                setValues((now) => ({ ...now, [key]: value }));
              }}
            />
          </div>
        ))}
      </form>
    </Dialog>
  );
}
