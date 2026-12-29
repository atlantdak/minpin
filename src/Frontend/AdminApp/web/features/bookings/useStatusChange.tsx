// useStatusChange.tsx — one booking status change with everything around it: the notice, Undo after a
// cancellation, the question about an employee's break and the words for a refusal. Shared by the
// booking page (FsmActionBar) and the one-tap Confirm of the lists (ConfirmBookingButton).
import type React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { TRANSITION_SUCCESS_MSG } from '@core/schemas/booking.schema';
import type { BookingStatus, CancellationInput } from '@core/schemas/booking.schema';
import { useTransitionStatus } from '@/features/bookings/useTransitionStatus';
import { useBreakOverlapConfirmation } from './useBreakOverlapConfirmation';
import { statusChangeErrorMessage } from './bookingWriteErrorMessages';
import { handleApiError } from '@core/errors';
import type { ApiError } from '@core/api/restClient';
import { useAppNotices } from '@web/providers/NoticesProvider';

interface Options {
  onChanged?: (target: BookingStatus) => void;
  /** The server no longer allows this step: the booking changed under the viewer. */
  onRefused?: (target: BookingStatus) => void;
}

export interface StatusChange {
  changeStatus: (target: BookingStatus, cancellation?: CancellationInput) => Promise<void>;
  isPending: boolean;
  /** Render it: the question about a break lives here. */
  dialog: React.ReactNode;
}

export function useStatusChange(bookingId: number, { onChanged, onRefused }: Options = {}): StatusChange {
  const { mutateAsync, isPending } = useTransitionStatus(bookingId);
  const { addNotice } = useAppNotices();
  const breakConfirmation = useBreakOverlapConfirmation();

  /**
   * Every status change, the Undo on the cancel toast included. Reviving a cancelled,
   * failed or draft booking re-checks its reservations: over a break the admin is asked first and the
   * change repeats with confirm_break_overlap (D18). Never rejects — every failure becomes a notice.
   */
  async function changeStatus(target: BookingStatus, cancellation?: CancellationInput, confirmBreakOverlap = false): Promise<void> {
    try {
      await mutateAsync({ targetStatus: target, ...(cancellation ? { cancellation } : {}), ...(confirmBreakOverlap ? { confirm_break_overlap: true } : {}) });
      onChanged?.(target);
      if (target === 'cancelled') {
        addNotice({
          status: 'success',
          content: TRANSITION_SUCCESS_MSG[target],
          actions: [
            {
              label: __('Undo (restore as Pending)', 'minpin'),
              onClick: () => void changeStatus('pending'),
            },
          ],
        });
      } else {
        addNotice({ status: 'success', content: TRANSITION_SUCCESS_MSG[target] });
      }
    } catch (err) {
      // Over a break the admin may override: ask once, then repeat with confirm_break_overlap.
      const question = confirmBreakOverlap ? null : breakConfirmation.askToBookDuringBreak(err);
      if (question) {
        if (await question) await changeStatus(target, cancellation, true);
        return;
      }
      // Refused over its reservations (a break without the right to override, a taken slot, a busy lock).
      const reservationMessage = statusChangeErrorMessage(err);
      if (reservationMessage !== null) {
        addNotice({ status: 'error', content: reservationMessage });
        return;
      }
      const result = handleApiError(err as ApiError, { resource: 'booking', action: 'transition' });
      if (result.reaction === 'refresh-allowed-actions') {
        onRefused?.(target);
      } else {
        addNotice({
          status: 'error',
          content:
            result.message ??
            __('The status was not changed. Please try again.', 'minpin'),
        });
      }
    }
  }

  return { changeStatus: (target, cancellation) => changeStatus(target, cancellation), isPending, dialog: breakConfirmation.dialog };
}
