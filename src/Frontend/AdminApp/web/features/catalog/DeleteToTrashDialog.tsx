// Moving an employee, a service or a location to Trashed. Their bookings stay, so the dialog counts them.
import React, { useMemo } from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import { ConfirmDialog } from '@web/components/feedback/ConfirmDialog';
import { useBookings } from '@/features/bookings/booking-queries';
import { SCHEDULED_STATUSES } from '@web/features/bookings/filters/bookingPresets';

interface Props {
  /** Whose bookings to count. */
  of: { employee_id: number } | { service_id: number } | { location_id: number };
  title: string;
  message: string;
  isDeleting: boolean;
  onConfirm: () => void;
  onCancel: () => void;
}

/** Mounted while open. */
export function DeleteToTrashDialog({ of, title, message, isDeleting, onConfirm, onCancel }: Props) {
  const from = useMemo(() => new Date().toISOString().replace(/\.\d{3}Z$/, 'Z'), []);
  const upcoming = useBookings({ ...of, status: [...SCHEDULED_STATUSES], slot_from: from, per_page: 1 });
  const total = upcoming.data?.totalItems ?? 0;

  return (
    <ConfirmDialog
      isOpen
      title={title}
      message={message}
      warning={total === 0 ? null : sprintf(
        /* translators: %d: number of bookings. */
        _n(
          '%d upcoming booking stays in the calendar. Move or cancel it yourself.',
          '%d upcoming bookings stay in the calendar. Move or cancel them yourself.',
          total,
          'minpin',
        ),
        total,
      )}
      confirmLabel={isDeleting ? __('Deleting…', 'minpin') : __('Delete', 'minpin')}
      destructive
      onConfirm={onConfirm}
      onCancel={onCancel}
    />
  );
}
