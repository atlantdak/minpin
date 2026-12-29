// The optional reason in the dialogs that cancel bookings.
import React from 'react';
import { __ } from '@wordpress/i18n';
import type { CancellationInput } from '@core/schemas/booking.schema';
import { STAFF_REASONS } from './bookingCancellation';

export const NO_REASON: CancellationInput = { reason: '', note: '', show_to_customer: false };

/** Undefined when staff said nothing: there is nothing to send. */
export function givenReason(value: CancellationInput): CancellationInput | undefined {
  return value.reason !== '' || value.note.trim() !== '' ? value : undefined;
}

const NOTE_LENGTH = 500;

interface Props {
  value: CancellationInput;
  onChange: React.Dispatch<React.SetStateAction<CancellationInput>>;
}

export function CancelReasonFields({ value, onChange }: Props) {
  const set = (part: Partial<CancellationInput>) => onChange((now) => ({ ...now, ...part }));
  return (
    <div className="cancel-reason">
      <label className="field">
        <span className="field__label">{__('Reason (optional)', 'minpin')}</span>
        <select
          className="field__select"
          value={value.reason}
          onChange={(e) => set({ reason: (e.target as HTMLSelectElement).value })}
        >
          <option value="">{__('Not specified', 'minpin')}</option>
          {STAFF_REASONS.map((reason) => (
            <option key={reason.value} value={reason.value}>{reason.label}</option>
          ))}
        </select>
      </label>
      <label className="field">
        <span className="field__label">{__('In your own words (optional)', 'minpin')}</span>
        <textarea
          className="field__input"
          rows={2}
          maxLength={NOTE_LENGTH}
          value={value.note}
          onInput={(e) => set({ note: (e.target as HTMLTextAreaElement).value })}
        />
      </label>
      <label className="cat-check">
        <input
          type="checkbox"
          checked={value.show_to_customer}
          onChange={(e) => set({ show_to_customer: (e.target as HTMLInputElement).checked })}
        />
        <span>{__('Show the reason to the customer on the booking page. Without this only staff sees it.', 'minpin')}</span>
      </label>
    </div>
  );
}
