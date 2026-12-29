// src/Frontend/AdminApp/web/features/bookings/BookingRow.tsx
// Task 6 (one table design system): 8-column grid row — When / Customer /
// Service & employee / Source / Amount / Status, plus the checkbox and actions
// columns. Replaces the previous 9-column layout (separate #id and Payment
// columns, uuid in the customer meta, DateTimeDisplay's "(= … local)" line).
//
// ARIA grid semantics unchanged from before:
//  - <div role="row"> / <div role="gridcell"> (CSS-grid layout)
//  - customer cell uses role="rowheader"
//  - row activates on Enter AND Space (decisions §2.7)
//  - checkbox cell calls e.stopPropagation() to not activate the row
//  - kebab cell calls e.stopPropagation()
//
import React from 'react';
import type { BookingEntity } from '@core/schemas/booking.schema';
import { Badge } from '@web/components/ui/Badge';
import { Avatar } from '@web/components/ui/Avatar';
import { Menu } from '@web/components/ui/Menu';
import { MoneyDisplay } from '@web/components/ui/MoneyDisplay';
import { bookingStatusTone, bookingStatusLabel } from '@web/components/ui/bookingStatusTone';
import { formatWhenPrimary, formatSiteTime, paymentWordOf } from './bookingRowFormat';
import { deriveBookingRowInfo, type VisitRange } from './deriveBookingRowInfo';
import { BookingCard } from './BookingCard';
import { ConfirmBookingButton } from './ConfirmBookingButton';
import { TO_CONFIRM_STATUSES } from './filters/bookingPresets';
import { originLabel } from './bookingCancellation';
import { bookingMenuItems } from './bookingMenuItems';
import { __, sprintf } from '@wordpress/i18n';

interface Props {
  booking: BookingEntity;
  onClick: (id: number) => void;
  onAction: (action: string, id: number) => void;
  siteTimezone?: string; // default 'UTC'
  locale?: string;       // default 'en-US' — boot.env.localeBcp47 when the caller has it
  selected?: boolean;   // aria-selected on row
  /** False: no checkbox, the cell stays empty. */
  selectable?: boolean;
  isChecked?: boolean;  // checkbox state for batch selection
  onCheck?: (id: number, checked: boolean) => void;
  /** The day is in the heading above: the row says only the time. */
  timeOnly?: boolean;
  /** The visits the list was asked for — see shownVisit(). */
  visitRange?: VisitRange;
  /** A pending booking can be confirmed right here. */
  canConfirm?: boolean;
  onConfirmed?: () => void;
  /** Set when the viewer may open customer profiles. */
  onOpenCustomer?: (customerId: number) => void;
}

/**
 * BookingRow — 8-column grid row for the bookings list.
 *
 * ARIA grid semantics:
 *  - role="row" with aria-selected, tabIndex=0
 *  - customer cell: role="rowheader"
 *  - other data cells: role="gridcell"
 *  - checkbox + kebab cells: role="gridcell" with stopPropagation on click
 *
 * Keyboard:
 *  - Enter: activate row (onClick)
 *  - Space: activate row (onClick)
 */
export function BookingRow({
  booking,
  onClick,
  onAction,
  siteTimezone = 'UTC',
  locale = 'en-US',
  selected = false,
  isChecked = false,
  onCheck,
  selectable = true,
  timeOnly = false,
  visitRange,
  canConfirm = false,
  onConfirmed,
  onOpenCustomer,
}: Props) {
  const { id, status, totals, currency, payment_status } = booking;

  // Shared with BookingCard.tsx — see deriveBookingRowInfo.ts.
  const { firstReservation, serviceLabel, employeeLocationLabel, customerSecondary } = deriveBookingRowInfo(booking, visitRange);
  const customer = booking.customer;

  // ── Amount secondary line: payment state in words ──────────────────────────
  const paymentWord = paymentWordOf(booking);

  const menuItems = bookingMenuItems(booking, onClick, onOpenCustomer);

  // ── Handlers ──────────────────────────────────────────────────────────────
  function handleRowClick() {
    onClick(id);
  }

  function handleRowKeyDown(e: React.KeyboardEvent<HTMLDivElement>) {
    if (e.key === 'Enter' || e.key === ' ') {
      e.preventDefault();
      onClick(id);
    }
  }

  function handleKebabClick(e: React.MouseEvent<HTMLButtonElement>) {
    e.stopPropagation();
    onAction('menu', id);
  }

  function handleCheckboxContainerClick(e: React.MouseEvent<HTMLDivElement>) {
    e.stopPropagation();
  }

  return (
    <>
    <div
      role="row"
      tabIndex={0}
      aria-selected={selected ? 'true' : 'false'}
      onClick={handleRowClick}
      onKeyDown={handleRowKeyDown}
      className={[
        'minpin-booking-row',
        selected ? 'minpin-booking-row--selected' : '',
        isChecked ? 'is-checked' : '',
      ].filter(Boolean).join(' ')}
    >
      {/* Column 1: Checkbox (stopPropagation so it doesn't activate row) */}
      <div role="gridcell" className="minpin-booking-check" onClick={handleCheckboxContainerClick} onKeyDown={(e) => e.stopPropagation()}>
        {selectable && (
          <input
            type="checkbox"
            checked={isChecked}
            onChange={(e) => onCheck?.(id, (e.target as HTMLInputElement).checked)}
            aria-label={__('Select booking', 'minpin')}
            onClick={(e) => e.stopPropagation()}
          />
        )}
      </div>

      {/* Column 2: When — "Sun, 31 May" / "11:00–11:30 · #16" */}
      <div role="gridcell" className="minpin-booking-when">
        {firstReservation ? (
          <div className="bk-cell">
            <span className="elv__row-name">
              {timeOnly
                ? `${formatSiteTime(firstReservation.start_gmt, siteTimezone)}–${formatSiteTime(firstReservation.end_gmt, siteTimezone)}`
                : formatWhenPrimary(firstReservation.start_gmt, siteTimezone, locale)}
            </span>
            <span className="elv__row-sub">
              {!timeOnly && `${formatSiteTime(firstReservation.start_gmt, siteTimezone)}–${formatSiteTime(firstReservation.end_gmt, siteTimezone)} · `}
              #{id}
            </span>
          </div>
        ) : (
          <span>—</span>
        )}
      </div>

      {/* Column 3: Customer (rowheader) — Avatar + name + phone/email */}
      <div role="rowheader" className="minpin-booking-customer">
        <Avatar name={customer.name || __('Guest', 'minpin')} size="sm" />
        <div className="bk-cell">
          <span className="elv__row-name">{customer.name || __('Guest', 'minpin')}</span>
          {customerSecondary && <span className="elv__row-sub" title={customerSecondary}>{customerSecondary}</span>}
        </div>
      </div>

      {/* Column 4: Service & employee — service primary, "employee · location" secondary */}
      <div role="gridcell" className="minpin-booking-service">
        <div className="bk-cell">
          <span className="elv__row-name">{serviceLabel}</span>
          {employeeLocationLabel && <span className="elv__row-sub">{employeeLocationLabel}</span>}
        </div>
      </div>

      {/* Column 5: Source */}
      <div role="gridcell" className="minpin-booking-origin">{originLabel(booking.origin)}</div>

      {/* Column 6: Amount — total primary (right), payment word secondary */}
      <div role="gridcell" className="minpin-booking-total">
        <div className="bk-cell bk-cell--right">
          <span className="elv__row-name"><MoneyDisplay amount={totals.total} currency={currency} /></span>
          <span className={`elv__row-sub ${paymentWord.className}`.trim()}>{paymentWord.label}</span>
        </div>
      </div>

      {/* Column 7: Status */}
      <div role="gridcell" className="minpin-booking-status">
        <Badge tone={bookingStatusTone(status)} withDot>
          {bookingStatusLabel(status)}
        </Badge>
      </div>

      {/* Column 8: Actions — shared "⋯" Menu (Task 7 controller addition: same
          component/look as every other table's row-action trigger). */}
      <div role="gridcell" className="minpin-booking-actions" onClick={(e) => e.stopPropagation()} onKeyDown={(e) => e.stopPropagation()}>
        {canConfirm && TO_CONFIRM_STATUSES.includes(status) && (
          <ConfirmBookingButton bookingId={id} customer={customer.name || __('Guest', 'minpin')} onConfirmed={onConfirmed} />
        )}
        <Menu
          trigger={
            <button
              type="button"
              className="row-actions-trigger"
              aria-label={sprintf(/* translators: %d: number of the booking. */ __('Actions for booking #%d', 'minpin'), id)}
              onClick={handleKebabClick}
            >
              ⋯
            </button>
          }
          items={menuItems}
          align="end"
          ariaLabel={sprintf(/* translators: %d: number of the booking. */ __('Actions for booking #%d', 'minpin'), id)}
        />
      </div>
    </div>

    {/* Task 8: below the 1040px "pane" container, this card renders
        instead of the grid row above — a separate sibling, not a CSS reflow
        of the same cells, since the card's meta line combines content
        (status badge + time) the grid row keeps in separate columns. CSS
        alone decides which of the two is visible at a given container
        width; both always exist in the DOM. */}
    <BookingCard
      booking={booking}
      selectable={selectable}
      onClick={onClick}
      siteTimezone={siteTimezone}
      locale={locale}
      isChecked={isChecked}
      onCheck={onCheck}
      inGrid
      timeOnly={timeOnly}
      visitRange={visitRange}
      canConfirm={canConfirm}
      onConfirmed={onConfirmed}
      menuItems={menuItems}
    />
    </>
  );
}
