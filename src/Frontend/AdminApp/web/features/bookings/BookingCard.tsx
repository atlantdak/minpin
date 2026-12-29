// src/Frontend/AdminApp/web/features/bookings/BookingCard.tsx
//
// Task 8 (phone): the bookings list's per-row narrow view — contract .bcard
// in docs/design/2026-09-15-bookings-round2/bookings-round2.html (.lr).
// Rendered by BookingRow.tsx as a sibling of the desktop grid row (CSS — the
// same "pane" container query Task 6 introduced — shows exactly one of the
// two at a given container width); also usable standalone wherever a
// booking needs a compact narrow row, e.g. a customer's bookings list on a
// narrow detail panel.
//
// Round 2: looks like the desktop table now, not a floating
// card — one shared .bookings-card frame at every width, rows divided by a
// hairline, checkbox ABOVE the avatar in one narrow lead column, select-all
// + count in BookingsList's own narrow header. See admin-spa.css's "BOOKING
// ROW — narrow panel / phone" section for the CSS contract.
//
// Tapping anywhere opens the booking: the name is the one real button and its
// hit area is stretched over the whole row in CSS. The checkbox, Confirm and
// the "⋯" menu are its siblings above that area, never its children, so no
// control sits inside another.
import React from 'react';
import type { BookingEntity } from '@core/schemas/booking.schema';
import { Avatar } from '@web/components/ui/Avatar';
import { Badge } from '@web/components/ui/Badge';
import { MoneyDisplay } from '@web/components/ui/MoneyDisplay';
import { Menu } from '@web/components/ui/Menu';
import { IconClock, IconMoreHorizontal } from '@web/components/ui/Icons';
import { bookingStatusTone, bookingStatusLabel } from '@web/components/ui/bookingStatusTone';
import { formatWhenPrimary, formatSiteTime, paymentWordOf } from './bookingRowFormat';
import { deriveBookingRowInfo, type VisitRange } from './deriveBookingRowInfo';
import { ConfirmBookingButton } from './ConfirmBookingButton';
import { TO_CONFIRM_STATUSES } from './filters/bookingPresets';
import { __, sprintf } from '@wordpress/i18n';

export interface BookingCardProps {
  booking: BookingEntity;
  onClick: (id: number) => void;
  siteTimezone?: string; // default 'UTC'
  locale?: string;       // default 'en-US'
  isChecked?: boolean;
  onCheck?: (id: number, checked: boolean) => void;
  /**
   * Hide the selection checkbox. Default true (bookings list behaviour
   * unchanged) — a customer's own bookings list has no
   * batch selection, so it passes false.
   */
  selectable?: boolean;
  /**
   * Hide the customer avatar/name. Default true (bookings list behaviour
   * unchanged) — a customer's own bookings list already
   * names the customer in the page header, so every row repeating it is
   * redundant; the service becomes the row's first line instead.
   */
  showCustomer?: boolean;
  /** Inside the list's role="grid": the card is one of its rows. */
  inGrid?: boolean;
  /** The day is in the heading above: "09:00, James Lopez". */
  timeOnly?: boolean;
  visitRange?: VisitRange;
  canConfirm?: boolean;
  onConfirmed?: () => void;
  /** Items of the "⋯" menu; no menu without them. */
  menuItems?: React.ComponentProps<typeof Menu>['items'];
}

/** "unpaid" → "Unpaid", "partially paid" → "Partially paid". */
function capitalize(word: string): string {
  return word.length === 0 ? word : word.charAt(0).toUpperCase() + word.slice(1);
}

export function BookingCard({
  booking,
  onClick,
  siteTimezone = 'UTC',
  locale = 'en-US',
  isChecked = false,
  onCheck,
  selectable = true,
  showCustomer = true,
  inGrid = false,
  timeOnly = false,
  visitRange,
  canConfirm = false,
  onConfirmed,
  menuItems,
}: BookingCardProps) {
  const { id, customer, status, payment_status, totals, currency } = booking;
  const { firstReservation, serviceLabel, employeeLocationLabel } = deriveBookingRowInfo(booking, visitRange);

  const name = customer.name || __('Guest', 'minpin');
  const time = firstReservation ? formatSiteTime(firstReservation.start_gmt, siteTimezone) : null;
  const whenLabel = firstReservation && !timeOnly
    ? `${formatWhenPrimary(firstReservation.start_gmt, siteTimezone, locale)} · ${time}`
    : null;
  const paymentWord = paymentWordOf(booking);
  const showConfirm = canConfirm && TO_CONFIRM_STATUSES.includes(status);
  const cell = inGrid ? 'gridcell' : undefined;

  return (
    <div
      role={inGrid ? 'row' : undefined}
      className={['bcard', selectable ? 'bcard--check' : '', isChecked ? 'is-checked' : '', showConfirm ? 'bcard--confirm' : ''].filter(Boolean).join(' ')}
    >
      {selectable && (
        <div role={cell} className="bcard__lead">
          <label className="bcard__check">
            <input
              type="checkbox"
              checked={isChecked}
              onChange={(e) => onCheck?.(id, (e.target as HTMLInputElement).checked)}
              aria-label={sprintf(/* translators: 1: booking number, 2: customer name. */ __('Select booking #%1$d, %2$s', 'minpin'), id, name)}
            />
          </label>
        </div>
      )}

      <div role={cell} className="bcard__mid">
        <button type="button" className="bcard__open" onClick={() => onClick(id)}>
          <span className="bcard__name">
            {/* Without the customer (their own page names them), the service leads. */}
            {showCustomer ? (timeOnly && time ? `${time}, ${name}` : name) : [serviceLabel, employeeLocationLabel].filter(Boolean).join(' · ')}
          </span>
          <span className="visually-hidden">{sprintf(/* translators: %d: booking number. */ __(', open booking #%d', 'minpin'), id)}</span>
        </button>
        {showCustomer && <span className="bcard__svc">{serviceLabel}</span>}
        {showCustomer && employeeLocationLabel && <span className="bcard__place">{employeeLocationLabel}</span>}
        <span className="bcard__meta">
          <Badge tone={bookingStatusTone(status)} withDot>{bookingStatusLabel(status)}</Badge>
          {whenLabel && (
            <span className="bcard__time">
              <IconClock size={13} aria-hidden={true} />
              {whenLabel}
            </span>
          )}
        </span>
      </div>

      <div role={cell} className="bcard__right">
        <b className="bcard__amt"><MoneyDisplay amount={totals.total} currency={currency} /></b>
        <span className={`bcard__pay ${paymentWord.className}`.trim()}>{capitalize(paymentWord.label)}</span>
      </div>

      {(showConfirm || menuItems) && (
          <div role={cell} className="bcard__actions">
            {showConfirm && <ConfirmBookingButton bookingId={id} customer={name} onConfirmed={onConfirmed} />}
            {menuItems && (
              <Menu
                trigger={
                  <button
                    type="button"
                    className="bcard__menu"
                    aria-label={sprintf(/* translators: %d: booking number. */ __('Actions for booking #%d', 'minpin'), id)}
                  >
                    <IconMoreHorizontal size={18} />
                  </button>
                }
                items={menuItems}
                align="end"
                ariaLabel={sprintf(__('Actions for booking #%d', 'minpin'), id)}
              />
            )}
          </div>
      )}
    </div>
  );
}
