import React, { useState } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { Dialog } from '@web/components/overlay/Dialog';
import { ApiError } from '@core/api/restClient';
import { handleApiError } from '@core/errors/handleApiError';

interface Props {
  bookingId: number;
  onDelete: () => Promise<void>;
  onClose: () => void;
}

export function HardDeleteDialog({ bookingId, onDelete, onClose }: Props) {
  const [checked, setChecked] = useState(false);
  const [retentionError, setRetentionError] = useState(false);

  async function handleSubmit() {
    try {
      await onDelete();
    } catch (err) {
      if (err instanceof ApiError) {
        const result = handleApiError(err, { resource: 'booking', action: 'delete' });
        if (result.kind === 'minpin_retention_required') {
          setRetentionError(true);
          return;
        }
      }
      throw err;
    }
  }

  return (
    <Dialog
      open={true}
      onClose={onClose}
      title={sprintf(/* translators: %d: number of the booking. */ __('Permanently delete booking #%d', 'minpin'), bookingId)}
      size="sm"
      footer={
        <>
          <button type="button" className="btn btn--outline" onClick={onClose}>{__('Cancel', 'minpin')}</button>
          <button
            type="button"
            className="btn btn--danger"
            disabled={!checked}
            onClick={() => void handleSubmit()}
          >
            {__('Delete permanently', 'minpin')}
          </button>
        </>
      }
    >
      {retentionError && (
        <div role="alert">{__('Refund required before delete — captured payments present.', 'minpin')}</div>
      )}
      <label>
        <input
          type="checkbox"
          checked={checked}
          aria-required="true"
          onChange={(e) => setChecked((e.target as HTMLInputElement).checked)}
        />
        {__('I understand this cannot be undone', 'minpin')}
      </label>
    </Dialog>
  );
}
