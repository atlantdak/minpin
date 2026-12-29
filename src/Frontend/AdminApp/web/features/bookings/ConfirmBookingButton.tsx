// ConfirmBookingButton.tsx — confirm a pending booking without opening it (bookings list, Overview).
import React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { useQueryClient } from '@tanstack/react-query';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { Button } from '@web/components/ui/Button';
import { useStatusChange } from './useStatusChange';

interface Props {
  bookingId: number;
  customer: string;
  /** The row is about to disappear or lose this button: move the focus somewhere that stays. */
  onConfirmed?: () => void;
}

export function ConfirmBookingButton({ bookingId, customer, onConfirmed }: Props) {
  const queryClient = useQueryClient();
  const { addNotice } = useAppNotices();
  const { changeStatus, isPending, dialog } = useStatusChange(bookingId, {
    onChanged: () => onConfirmed?.(),
    onRefused: () => {
      addNotice({ status: 'error', content: sprintf(/* translators: %d: booking number. */ __('Booking #%d has changed since this page loaded. The page is up to date now.', 'minpin'), bookingId) });
      void queryClient.invalidateQueries({ queryKey: ['bookings'] });
      void queryClient.invalidateQueries({ queryKey: ['overview'] });
    },
  });
  return (
    <>
      <Button
        variant="outline"
        size="control"
        loading={isPending}
        aria-label={sprintf(/* translators: 1: booking number, 2: customer name. */ __('Confirm booking #%1$d, %2$s', 'minpin'), bookingId, customer)}
        onClick={() => void changeStatus('confirmed')}
      >
        {__('Confirm', 'minpin')}
      </Button>
      {dialog}
    </>
  );
}
