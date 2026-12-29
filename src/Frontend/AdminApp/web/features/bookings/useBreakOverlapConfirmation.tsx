// src/Frontend/AdminApp/web/features/bookings/useBreakOverlapConfirmation.tsx
//
// Asks the admin before a booking write lands in an employee's break.
// The status changes use it: a status-only PUT that revives a cancelled, failed or draft booking
// re-checks its reservations, and over a break the server answers 400 minpin_reservation_in_break
// with data.can_override. With the right to override, the caller asks here and, on "Book anyway",
// repeats the same write with confirm_break_overlap.
import React, { useCallback, useEffect, useRef, useState } from 'react';
import { __ } from '@wordpress/i18n';
import { ConfirmDialog } from '@web/components/feedback/ConfirmDialog';
import { parseBookingWriteError, type BookingWriteError } from '@/features/bookings/bookingWriteErrors';
import { breakConfirmMessage } from './bookingWriteErrorMessages';

type InBreak = Extract<BookingWriteError, { kind: 'reservation_in_break' }>;

export interface BreakOverlapConfirmation {
  /**
   * For a minpin_reservation_in_break error the admin may override: opens the dialog and resolves
   * true on "Book anyway", false on Cancel. For any other error returns null synchronously, so the
   * caller handles it at once, with no extra wait.
   */
  askToBookDuringBreak: (error: unknown) => Promise<boolean> | null;
  /** The "Book during a break?" dialog; render it once in the component that asks. */
  dialog: React.ReactElement;
}

export function useBreakOverlapConfirmation(): BreakOverlapConfirmation {
  const [asking, setAsking] = useState<InBreak | null>(null);
  const answerRef = useRef<((confirmed: boolean) => void) | null>(null);

  const answer = useCallback((confirmed: boolean) => {
    const resolve = answerRef.current;
    answerRef.current = null;
    setAsking(null);
    resolve?.(confirmed);
  }, []);

  // A question left open when the component goes away counts as declined, so no caller waits forever.
  useEffect(() => () => {
    answerRef.current?.(false);
    answerRef.current = null;
  }, []);

  const askToBookDuringBreak = useCallback((error: unknown): Promise<boolean> | null => {
    const writeError = parseBookingWriteError(error);
    if (writeError.kind !== 'reservation_in_break' || !writeError.canOverride) return null;
    // A newer question replaces one still open; the older write is left unchanged.
    answerRef.current?.(false);
    return new Promise<boolean>((resolve) => {
      answerRef.current = resolve;
      setAsking(writeError);
    });
  }, []);

  const dialog = (
    <ConfirmDialog
      isOpen={asking !== null}
      title={__('Book during a break?', 'minpin')}
      message={asking ? breakConfirmMessage(asking) : ''}
      confirmLabel={__('Book anyway', 'minpin')}
      cancelLabel={__('Cancel', 'minpin')}
      onConfirm={() => answer(true)}
      onCancel={() => answer(false)}
    />
  );

  return { askToBookDuringBreak, dialog };
}
