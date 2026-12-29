import React, { useState } from 'react';
import { __ } from '@wordpress/i18n';
import { ZodError } from 'zod';
import { useCreateCustomer } from '@/features/customers/useCreateCustomer';
import { handleApiError } from '@core/errors';
import { ApiError } from '@core/api/restClient';
import type { CustomerEntity } from '@core/schemas/customer.schema';

interface Props {
  /** Pre-fills the first-name field with text from the typeahead query, if any. */
  initialQuery?: string;
  /**
   * Called with the newly created (or matched) CustomerEntity and the HTTP status code.
   * status === 201 → new customer created.
   * status === 200 → existing customer matched by email.
   */
  onCreate: (customer: CustomerEntity, status: number) => void;
  onCancel: () => void;
}

/**
 * Inline mini-form rendered inside the typeahead dropdown for quick customer creation.
 *
 * Validation rules (§2.7, D13):
 * - first_name and last_name are required (submit button disabled otherwise).
 * - At least one of email OR phone must be provided before the form is submitted.
 */
export function InlineCreatePopover({ initialQuery = '', onCreate, onCancel }: Props) {
  const [firstName, setFirstName] = useState('');
  const [lastName, setLastName] = useState('');
  const [email, setEmail] = useState('');
  const [phone, setPhone] = useState('');
  const [notes, setNotes] = useState('');
  const [validationError, setValidationError] = useState('');
  const [submitError, setSubmitError] = useState('');
  const { mutateAsync, isPending } = useCreateCustomer();

  const isFormReady = firstName.trim().length > 0 && lastName.trim().length > 0;

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!email.trim() && !phone.trim()) {
      setValidationError(__('At least one of email or phone is required.', 'minpin'));
      return;
    }
    setValidationError('');
    setSubmitError('');
    try {
      const { customer, status } = await mutateAsync({
        first_name: firstName.trim(),
        last_name: lastName.trim(),
        ...(email.trim() ? { email: email.trim() } : {}),
        ...(phone.trim() ? { phone: phone.trim() } : {}),
        ...(notes.trim() ? { notes: notes.trim() } : {}),
      });
      onCreate(customer, status);
    } catch (err) {
      if (err instanceof ApiError) {
        const result = handleApiError(err, { resource: 'customer', action: 'create' });
        setSubmitError(result.message ?? __('An error occurred. Please try again.', 'minpin'));
      } else if (err instanceof ZodError) {
        // The POST succeeded but the reply does not match CustomerEntitySchema: the customer
        // exists and cannot be selected from here. Never report this as success (F43).
        setSubmitError(__('The customer was saved, but this screen could not read the reply. Find the customer under Existing customer.', 'minpin'));
      } else {
        setSubmitError(__('An unexpected error occurred. Please try again.', 'minpin'));
      }
    }
  };

  return (
    <div className="minpin-inline-create-popover" role="group" aria-label={__('Create new customer', 'minpin')}>
      <form onSubmit={handleSubmit}>
        <label htmlFor="icp-first-name" className="bk-label">{__('First name', 'minpin')}</label>
        <input
          id="icp-first-name"
          type="text"
          className="bk-input"
          value={firstName}
          onInput={(e) => setFirstName((e.target as HTMLInputElement).value)}
        />

        <label htmlFor="icp-last-name" className="bk-label">{__('Last name', 'minpin')}</label>
        <input
          id="icp-last-name"
          type="text"
          className="bk-input"
          value={lastName}
          onInput={(e) => setLastName((e.target as HTMLInputElement).value)}
        />

        <label htmlFor="icp-email" className="bk-label">{__('Email', 'minpin')}</label>
        <input
          id="icp-email"
          type="email"
          className="bk-input"
          value={email}
          onInput={(e) => setEmail((e.target as HTMLInputElement).value)}
        />

        <label htmlFor="icp-phone" className="bk-label">{__('Phone', 'minpin')}</label>
        <input
          id="icp-phone"
          type="tel"
          className="bk-input"
          value={phone}
          onInput={(e) => setPhone((e.target as HTMLInputElement).value)}
        />

        <label htmlFor="icp-notes" className="bk-label">{__('Notes', 'minpin')}</label>
        <textarea
          id="icp-notes"
          className="bk-textarea"
          value={notes}
          onInput={(e) => setNotes((e.target as HTMLTextAreaElement).value)}
        />

        {validationError && (
          <p role="alert" className="minpin-field-error">
            {validationError}
          </p>
        )}

        {submitError && (
          <p role="alert" className="minpin-field-error">
            {submitError}
          </p>
        )}

        <div className="minpin-inline-create-popover__actions">
          <button type="button" className="btn btn--outline" onClick={onCancel}>
            {__('Cancel', 'minpin')}
          </button>
          <button type="submit" className="btn btn--primary" disabled={!isFormReady || isPending}>
            {__('Create customer', 'minpin')}
          </button>
        </div>
      </form>
    </div>
  );
}
