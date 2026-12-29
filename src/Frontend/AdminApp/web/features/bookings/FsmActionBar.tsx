// FsmActionBar.tsx — booking status actions in the detail page header (Stage 2, Task 10).
//
// The header used to carry four equal buttons inside a hero card. Now:
// - one filled primary button: the forward step ("Confirm" when allowed, else "Mark completed");
// - at most one outline secondary button: a non-destructive step ("Put on hold", "Restore as Pending"),
//   or "Mark no-show" next to "Mark completed" — the two ways a confirmed visit ends;
// - everything else in a "More actions" menu: non-destructive items, a separator, then destructive
//   items in danger colour. Destructive steps still ask first (ConfirmDialog).
// The bar stands in the status card, so a phone has room for all of it.

import React, { useState } from 'react';
import {
  BOOKING_TRANSITIONS,
  BOOKING_TRANSITION_LABELS,
} from '@core/schemas/booking.schema';
import type { BookingStatus } from '@core/schemas/booking.schema';
import type { BookingCapabilities } from '@core/types/boot-payload';
import { ConfirmDialog } from '@web/components/feedback/ConfirmDialog';
import { Menu, type MenuItem } from '@web/components/ui/Menu';
import { Button } from '@web/components/ui/Button';
import { IconMoreHorizontal } from '@web/components/ui/Icons';
import { useStatusChange } from './useStatusChange';
import { CancelReasonFields, NO_REASON, givenReason } from './CancelReasonFields';
import { __ } from '@wordpress/i18n';

/** Destructive targets, in menu order. Each one asks for confirmation before it runs. */
const DESTRUCTIVE_ORDER: BookingStatus[] = ['cancelled', 'failed', 'no-show', 'refunded'];

export interface BookingActionPlan {
  /** The forward step, rendered as the filled button. */
  primary: BookingStatus | null;
  /** One step shown as an outline button. */
  secondary: BookingStatus | null;
  /** Remaining non-destructive steps — menu, above the separator. */
  menu: BookingStatus[];
  /** Destructive steps — menu only, below the separator, danger colour. */
  destructive: BookingStatus[];
}

/**
 * Sorts the transitions the FSM allows from `status` into header slots. Pure; exported for tests.
 *
 * "Refunded" is not offered: it moved no money, so the booking said one thing and the payment
 * another. A refund is made in the Payment card, and a full one sets the status itself.
 *
 * @param ahead the visit has not started: how it ended is not the next step yet, only a rare one
 */
export function planBookingActions(status: BookingStatus, ahead = false): BookingActionPlan {
  const targets: BookingStatus[] = (BOOKING_TRANSITIONS[status] ?? []).filter((t) => t !== 'refunded');
  if (status === 'completed') return { primary: null, secondary: 'confirmed', menu: [], destructive: [] };
  if (ahead && status === 'confirmed') {
    return { primary: null, secondary: null, menu: ['pending', 'completed'], destructive: ['cancelled', 'no-show'] };
  }
  const primary: BookingStatus | null = targets.includes('confirmed')
    ? 'confirmed'
    : targets.includes('completed')
      ? 'completed'
      : null;
  const safe = targets.filter((t) => t !== primary && !DESTRUCTIVE_ORDER.includes(t));
  // Next to a forward step, a backward "Restore as Pending" is not the obvious alternative: it goes
  // to the menu. Without a forward step (cancelled, failed) restoring is the main way on.
  const secondaryOrder: BookingStatus[] = primary ? ['on-hold', 'completed'] : ['pending', 'on-hold'];
  const secondary = primary === 'completed' && targets.includes('no-show')
    ? 'no-show'
    : secondaryOrder.find((t) => safe.includes(t)) ?? null;
  return {
    primary,
    secondary,
    menu: safe.filter((t) => t !== secondary),
    destructive: DESTRUCTIVE_ORDER.filter((t) => t !== secondary && targets.includes(t)),
  };
}

function actionLabel(from: BookingStatus, target: BookingStatus): string {
  return from === 'completed' && target === 'confirmed' ? __('Back to Confirmed', 'minpin') : BOOKING_TRANSITION_LABELS[target];
}

function menuLabel(target: BookingStatus): string {
  return target === 'cancelled' ? __('Cancel booking…', 'minpin') : BOOKING_TRANSITION_LABELS[target];
}

interface Props {
  status: BookingStatus;
  bookingId: number;
  /** No visit of the booking has started. */
  ahead?: boolean;
  onTransition: (target: BookingStatus) => void;
  capabilities: BookingCapabilities;
  onRefetch?: () => void;
  /** When provided, a "Hard delete…" item appears at the end of the menu and this fn is called. */
  onHardDelete?: () => void;
}

export function FsmActionBar({
  status,
  bookingId,
  ahead = false,
  onTransition,
  capabilities,
  onRefetch,
  onHardDelete,
}: Props) {
  const [pendingTarget, setPendingTarget] = useState<BookingStatus | null>(null);
  const [cancellation, setCancellation] = useState(NO_REASON);
  const [flashError, setFlashError] = useState<BookingStatus | null>(null);
  // Hooks run on every render: called before the early returns below.
  const { changeStatus: executeTransition, isPending, dialog: breakDialog } = useStatusChange(bookingId, {
    onChanged: onTransition,
    onRefused: (target) => {
      setFlashError(target);
      setTimeout(() => setFlashError(null), 300);
      onRefetch?.();
    },
  });

  if (!capabilities.manage_bookings) return null;

  const plan = planBookingActions(status, ahead);
  /** "Completed" or "no-show" before the visit began is more often a slip than a wish. */
  const isEarly = (target: BookingStatus) => ahead && (target === 'completed' || target === 'no-show');

  function requestTransition(target: BookingStatus) {
    if (DESTRUCTIVE_ORDER.includes(target) || isEarly(target)) {
      setCancellation(NO_REASON);
      setPendingTarget(target);
    } else {
      void executeTransition(target);
    }
  }

  async function handleConfirm() {
    if (pendingTarget !== null) {
      const target = pendingTarget;
      setPendingTarget(null);
      await executeTransition(target, target === 'cancelled' ? givenReason(cancellation) : undefined);
    }
  }

  const showSecondaryButton = plan.secondary !== null;
  const safeInMenu = plan.menu;

  const items: MenuItem[] = [
    ...safeInMenu.map((target) => ({
      id: `transition-${target}`,
      label: menuLabel(target),
      disabled: isPending,
      onSelect: () => requestTransition(target),
    })),
    ...plan.destructive.map((target) => ({
      id: `transition-${target}`,
      label: menuLabel(target),
      destructive: true,
      disabled: isPending,
      onSelect: () => requestTransition(target),
    })),
    ...(onHardDelete
      ? [{ id: 'hard-delete', label: __('Hard delete…', 'minpin'), destructive: true, onSelect: () => onHardDelete() }]
      : []),
  ];
  // One separator between the safe group and the destructive group, only when both exist.
  if (safeInMenu.length > 0 && items.length > safeInMenu.length) {
    items[safeInMenu.length] = { ...items[safeInMenu.length], dividerBefore: true };
  }

  if (plan.primary === null && !showSecondaryButton && items.length === 0) return null;

  const buttonName = (target: BookingStatus) =>
    `${actionLabel(status, target)} ${__('booking', 'minpin')} #${bookingId}`;

  return (
    <>
      <div
        className="minpin-fsm-action-bar"
        role="group"
        aria-label={`${__('Actions for booking', 'minpin')} #${bookingId}`}
        aria-busy={isPending}
      >
        {showSecondaryButton && plan.secondary !== null && (
          <Button
            variant={flashError === plan.secondary ? 'danger' : 'outline'}
            size="control"
            aria-label={buttonName(plan.secondary)}
            disabled={isPending}
            onClick={() => requestTransition(plan.secondary as BookingStatus)}
          >
            {actionLabel(status, plan.secondary)}
          </Button>
        )}
        {/* Primary last, at the far right (the admin's button-order rule): More sits before it. */}
        {items.length > 0 && (
          <Menu
            align="end"
            ariaLabel={__('More actions', 'minpin')}
            trigger={
              <Button variant="outline" size="control" iconOnly aria-label={__('More actions', 'minpin')}>
                <IconMoreHorizontal size={18} />
              </Button>
            }
            items={items}
          />
        )}
        {plan.primary !== null && (
          <Button
            variant={flashError === plan.primary ? 'danger' : 'primary'}
            size="control"
            aria-label={buttonName(plan.primary)}
            disabled={isPending}
            onClick={() => requestTransition(plan.primary as BookingStatus)}
          >
            {BOOKING_TRANSITION_LABELS[plan.primary]}
          </Button>
        )}
      </div>

      <ConfirmDialog
        isOpen={pendingTarget !== null}
        title={
          pendingTarget !== null
            ? `${BOOKING_TRANSITION_LABELS[pendingTarget]} ${__('booking', 'minpin')} #${bookingId}?`
            : ''
        }
        message={
          pendingTarget === 'cancelled'
            ? (
              <>
                {__('Its time slot becomes free for new bookings. The customer gets a cancellation email if that notification is turned on. You can restore the booking later.', 'minpin')}
                <CancelReasonFields value={cancellation} onChange={setCancellation} />
              </>
            )
            : pendingTarget !== null && isEarly(pendingTarget)
              ? __('This visit has not started yet. Its time becomes free for new bookings, and no reminder is sent. You can take it back later.', 'minpin')
              : __('This action will change the booking status.', 'minpin')
        }
        // Every status can be taken back, so "cannot be undone" would be untrue.
        warning={null}
        destructive={pendingTarget !== 'completed'}
        {...(pendingTarget === 'cancelled'
          ? { confirmLabel: __('Cancel booking', 'minpin'), cancelLabel: __('Keep booking', 'minpin') }
          : {})}
        onConfirm={() => void handleConfirm()}
        onCancel={() => setPendingTarget(null)}
      />

      {breakDialog}
    </>
  );
}
