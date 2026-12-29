import React, { useEffect, useState } from 'react';
import { __ } from '@wordpress/i18n';
import { SectionCard } from '@web/components/layout/SectionCard';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { useUnsavedChanges } from '@web/providers/DirtyNavigationContext';
import { useRestClient } from '@web/providers/RestClientProvider';
import { useUpdateCustomer } from '@core/queries/useCustomers';

export function CustomerNotes({ customerId, notes, canEdit }: { customerId: number; notes: string; canEdit: boolean }) {
  const update = useUpdateCustomer(useRestClient());
  const { addNotice } = useAppNotices();
  const [text, setText] = useState(notes);
  useEffect(() => setText(notes), [notes]);
  useUnsavedChanges(canEdit && text !== notes);

  return (
    <SectionCard title={__('Notes', 'minpin')}>
      {canEdit ? (
        <div className="cat-day">
          <textarea
            className="field__input"
            rows={4}
            aria-label={__('Notes', 'minpin')}
            aria-describedby="minpin-customer-notes-help"
            value={text}
            onInput={(e) => setText((e.target as HTMLTextAreaElement).value)}
          />
          <span className="field__help" id="minpin-customer-notes-help">{__('Only your team sees these', 'minpin')}</span>
          {text !== notes && (
            <div className="cat-notes__actions">
              <button type="button" className="btn btn--outline" onClick={() => setText(notes)}>{__('Cancel', 'minpin')}</button>
              <button
                type="button"
                className="btn btn--primary"
                disabled={update.isPending}
                onClick={() => update.mutate({ id: customerId, data: { notes: text } }, {
                  onSuccess: () => addNotice('success', __('Notes saved', 'minpin')),
                  onError: (err) => addNotice('error', err.message),
                })}
              >
                {update.isPending ? __('Saving…', 'minpin') : __('Save notes', 'minpin')}
              </button>
            </div>
          )}
        </div>
      ) : (
        <p className="cat-note">{notes || __('No notes.', 'minpin')}</p>
      )}
    </SectionCard>
  );
}
