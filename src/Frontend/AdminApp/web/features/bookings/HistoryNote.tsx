import React, { useState } from 'react';
import { __ } from '@wordpress/i18n';
import { Button } from '@web/components/ui/Button';
import { useAddHistoryNote } from '@/features/bookings/useAddHistoryNote';

/** An own entry of staff in the history of the booking. */
export function HistoryNote({ bookingId }: { bookingId: number }) {
  const [text, setText] = useState('');
  const add = useAddHistoryNote(bookingId);
  const id = `booking-${bookingId}-history-note`;

  return (
    <form
      className="history-note"
      onSubmit={(e) => {
        e.preventDefault();
        if (text.trim() !== '' && !add.isPending) add.mutate(text.trim(), { onSuccess: () => setText('') });
      }}
    >
      <label className="field__label" htmlFor={id}>{__('Add an entry', 'minpin')}</label>
      <textarea
        id={id}
        className="bk-textarea"
        rows={2}
        maxLength={1000}
        placeholder={__('For example, called the customer and agreed on the time', 'minpin')}
        value={text}
        onChange={(e) => setText((e.target as HTMLTextAreaElement).value)}
        disabled={add.isPending}
      />
      {add.isError && <p className="field__error" role="alert">{add.error.message || __('The entry was not saved. Try again.', 'minpin')}</p>}
      <div className="history-note__actions">
        <Button type="submit" variant="outline" size="sm" disabled={text.trim() === ''} loading={add.isPending}>{__('Add entry', 'minpin')}</Button>
      </div>
    </form>
  );
}
