import React, { useState } from 'react';
import { __ } from '@wordpress/i18n';
import { Button } from '@web/components/ui/Button';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { useUnsavedChanges } from '@web/providers/DirtyNavigationContext';
import { useUpdateBooking } from '@/features/bookings/useUpdateBooking';
import type { BookingEntity } from '@core/schemas/booking.schema';

export interface Notes {
  customer: string;
  internal: string;
}

/** What the customer said and what staff writes for itself are two fields: only the first one is in emails. */
export function BookingNotesFields({ value, onChange, disabled }: {
  value: Notes;
  onChange: (value: Notes) => void;
  disabled?: boolean;
}) {
  const field = (name: keyof Notes, label: string, help: string) => (
    <div className="field" key={name}>
      <label className="field__label" htmlFor={`minpin-note-${name}`}>{label}</label>
      <textarea
        id={`minpin-note-${name}`}
        className="bk-textarea"
        rows={3}
        value={value[name]}
        aria-describedby={`minpin-note-${name}-help`}
        onChange={(e) => onChange({ ...value, [name]: (e.target as HTMLTextAreaElement).value })}
        disabled={disabled}
      />
      <p id={`minpin-note-${name}-help`} className="field__help">{help}</p>
    </div>
  );

  return (
    <div className="booking-notes">
      {field('customer', __('Customer note', 'minpin'), __('The customer’s wishes. The customer can see it in emails.', 'minpin'))}
      {field('internal', __('Internal note', 'minpin'), __('Only your team sees it.', 'minpin'))}
    </div>
  );
}

/** The "Notes" card of a booking. */
export function BookingNotes({ booking, readOnly }: { booking: BookingEntity; readOnly: boolean }) {
  const saved: Notes = { customer: booking.customer_notes ?? '', internal: booking.internal_notes ?? '' };
  const [draft, setDraft] = useState<Notes | null>(null);
  const [error, setError] = useState<string | null>(null);
  const { mutateAsync, isPending } = useUpdateBooking(booking.id);
  const { addNotice } = useAppNotices();
  useUnsavedChanges(draft !== null && (draft.customer !== saved.customer || draft.internal !== saved.internal));

  if (draft === null) {
    return (
      <div className="booking-notes">
        <dl className="booking-notes__list">
          <div>
            <dt>{__('Customer note', 'minpin')}</dt>
            <dd className="detail-notes">{saved.customer.trim() || '—'}</dd>
          </div>
          <div>
            <dt>{__('Internal note', 'minpin')}</dt>
            <dd className="detail-notes">{saved.internal.trim() || '—'}</dd>
          </div>
        </dl>
        {!readOnly && (
          <div>
            <Button variant="outline" size="sm" onClick={() => { setError(null); setDraft(saved); }}>{__('Edit notes', 'minpin')}</Button>
          </div>
        )}
      </div>
    );
  }

  async function save(notes: Notes) {
    setError(null);
    try {
      await mutateAsync({ customer_notes: notes.customer.trim(), internal_notes: notes.internal.trim() });
      setDraft(null);
      addNotice({ status: 'success', content: __('Notes saved', 'minpin') });
    } catch (err) {
      setError((err as Error).message || __('The notes were not saved. Try again.', 'minpin'));
    }
  }

  return (
    <form onSubmit={(e) => { e.preventDefault(); if (!isPending) void save(draft); }}>
      <BookingNotesFields value={draft} onChange={setDraft} disabled={isPending} />
      {error && <p className="field__error" role="alert">{error}</p>}
      <div className="booking-notes__actions">
        <Button variant="outline" size="sm" onClick={() => setDraft(null)} disabled={isPending}>{__('Cancel', 'minpin')}</Button>
        <Button type="submit" variant="primary" size="sm" loading={isPending}>{__('Save notes', 'minpin')}</Button>
      </div>
    </form>
  );
}
