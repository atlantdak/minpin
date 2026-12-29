/**
 * BatchActionsBar — M1.9, pinned to the bottom of the screen + restyled.
 * Round 2 Task 2: real actions — a danger-outline "Cancel bookings…" and a primary
 * "Change status ▾" menu whose targets and eligibility come only from the booking
 * status FSM (BOOKING_TRANSITIONS), not a hand-picked list.
 *
 * Sticky bar shown when 1+ bookings are selected for batch actions.
 * Shows selection count, action buttons, and progress during batch run.
 * Integrates with useBatchAction and useBookingSelection hooks.
 *
 * Task 7: rendered through the shared PageFooter portal (web/shell/PageFooterSlot.tsx —
 * the same mechanism ScheduleEditor.tsx uses for StickyActionBar) only while at least
 * one row is selected, so it is always visible without pushing the "select all" case
 * below the fold. Kept as its own component/class (not StickyActionBar) because its
 * phone layout deliberately differs: two rows — count + "Deselect all" on the first,
 * the two actions side by side on the second.
 *
 * The cancel button only asks for the step and carries no number: BookingsListPage
 * works out which selected bookings can be cancelled, and its confirmation dialog says
 * how many will be and how many stay as they are, then runs the batch.
 */
import React from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Button } from '@web/components/ui/Button';
import { Menu, type MenuItem } from '@web/components/ui/Menu';
import { IconChevronDown } from '@web/components/ui/Icons';
import { PageFooter } from '@web/shell/PageFooterSlot';
import type { BatchProgress } from './hooks/useBatchAction';
import { BOOKING_TRANSITIONS, BOOKING_TRANSITION_LABELS, type BookingStatus } from '@core/schemas/booking.schema';

/** The four bulk status targets the bar offers — everything else (draft/pending/
 * cancelled/failed/refunded) is either not a forward step or set by the system. */
export type BulkStatusTarget = 'confirmed' | 'completed' | 'no-show' | 'on-hold';
export const BULK_STATUS_TARGETS: BulkStatusTarget[] = ['confirmed', 'completed', 'no-show', 'on-hold'];

/** Selected ids whose current status may move to `target` — BOOKING_TRANSITIONS only. */
export function eligibleForStatus(
  ids: number[],
  statusById: Map<number, BookingStatus>,
  target: BookingStatus,
): number[] {
  return ids.filter((id) => {
    const status = statusById.get(id);
    // A finished visit goes back to Confirmed one at a time, on its own page.
    return status !== undefined && !(status === 'completed' && target === 'confirmed') && BOOKING_TRANSITIONS[status].includes(target);
  });
}

interface BatchActionsBarProps {
  selectedIds: number[];
  /** Status of every selected booking (only bookings on screen are selected). */
  statusById: Map<number, BookingStatus>;
  onClearSelection: () => void;
  onChangeStatus: (target: BulkStatusTarget, ids: number[]) => void;
  onCancel: () => void;
  isRunning?: boolean;
  progress?: BatchProgress | null;
  onAbort?: () => void;
}

export function BatchActionsBar({
  selectedIds,
  statusById,
  onClearSelection,
  onChangeStatus,
  onCancel,
  isRunning = false,
  progress,
  onAbort,
}: BatchActionsBarProps) {
  if (selectedIds.length === 0) return null;

  const n = selectedIds.length;

  const statusItems: MenuItem[] = BULK_STATUS_TARGETS.map((target) => {
    const eligible = eligibleForStatus(selectedIds, statusById, target);
    const description =
      eligible.length === 0
        ? __('None of the selected can change to this', 'minpin')
        : eligible.length === n
          ? sprintf(__('All %d change', 'minpin'), n)
          : sprintf(
              __('%1$d of %2$d change, the rest stay as they are', 'minpin'),
              eligible.length,
              n,
            );
    return {
      id: target,
      label: BOOKING_TRANSITION_LABELS[target],
      description,
      disabled: eligible.length === 0,
      onSelect: () => onChangeStatus(target, eligible),
    };
  });

  return (
    <PageFooter>
      <div className="batch-actions-bar" role="toolbar" aria-label={__('Batch actions', 'minpin')}>
        {/* Left: selection count + deselect */}
        <div className="batch-actions-bar__info">
          <span className="batch-actions-bar__count">
            {sprintf(_n('%d booking selected', '%d bookings selected', n, 'minpin'), n)}
          </span>
          <Button variant="ghost" size="sm" onClick={onClearSelection}>
            {__('Deselect all', 'minpin')}
          </Button>
        </div>

        {/* Right: progress (while running) + actions. */}
        <div className="batch-actions-bar__actions">
          {isRunning && progress && (
            <span className="batch-actions-bar__progress">
              {progress.done} / {progress.total}
            </span>
          )}
          {isRunning && onAbort && (
            <Button
              variant="outline"
              size="sm"
              onClick={onAbort}
              aria-label={__('Stop the batch action', 'minpin')}
            >
              {__('Stop', 'minpin')}
            </Button>
          )}
          {!isRunning && (
            <>
              <Button variant="danger-outline" size="sm" onClick={onCancel}>
                {_n('Cancel booking…', 'Cancel bookings…', n, 'minpin')}
              </Button>
              <Menu
                align="end"
                ariaLabel={__('Change status', 'minpin')}
                header={sprintf(_n('Set status for %d booking', 'Set status for %d bookings', n, 'minpin'), n)}
                footer={__('To cancel, use “Cancel bookings” — it asks first.', 'minpin')}
                items={statusItems}
                trigger={
                  <Button variant="primary" size="sm">
                    {__('Change status', 'minpin')}
                    <IconChevronDown size={14} aria-hidden={true} />
                  </Button>
                }
              />
            </>
          )}
        </div>
      </div>
    </PageFooter>
  );
}
