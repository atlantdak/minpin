// src/Frontend/AdminApp/web/features/bookings/PaymentCard.tsx
//
// Body of the booking detail's Payment card (Stage 2, Task 11). Replaces the totals table
// (BookingSummary) and the payments section (PaymentsSection + PaymentRow + RefundFormButton +
// RefundForm + RefundRow) on this page:
//   - one line per reservation, discount and tax lines, Total, Paid, Refunded (only when > 0);
//   - the highlighted "Amount due" = max(0, total − paid), or "Paid in full"; none for a cancelled
//     or failed booking;
//   - the payments, each with its refunds under it, and a "Refund" button that opens RefundDialog.
// All arithmetic is in whole cents (paymentMath.ts).
//
// Visibility: the viewer needs minpin_read_payments OR minpin_manage_payments; the Refund
// button needs minpin_manage_payments, which POST /refunds requires. Hidden, never disabled (D18).

import React, { useEffect, useRef, useState } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { Badge, type BadgeTone } from '@web/components/ui/Badge';
import { Button } from '@web/components/ui/Button';
import { MoneyDisplay, useMoneyFormatter } from '@web/components/ui/MoneyDisplay';
import { useOptionalBootPayload } from '@web/providers/BootProvider';
import { centsToAmount, moneyToCents } from '@core/format/money';
import { formatSiteLongDate } from '@core/time/siteTime';
import type { BookingEntity } from '@core/schemas/booking.schema';
import type { BookingCapabilities } from '@core/types/boot-payload';
import type { PaymentEntity, PaymentStatus, RefundEntity } from '@core/schemas/payment.schema';
import { formatMinutes, formatSiteTime, reservationMinutes } from './bookingRowFormat';
import { canRefundPayment, canSeePayments, refundableCents, summarizeBookingPayments } from './paymentMath';
import { RefundDialog } from './RefundDialog';
import { HoldDialog } from './HoldDialog';
import { RecordPaymentDialog } from './RecordPaymentDialog';
import { BookingCoupon } from './BookingCoupon';

interface Props {
  booking: BookingEntity;
  capabilities: BookingCapabilities;
}

/**
 * Names a gateway as the server does ("pay_at_office" → "Pay at office"). One the server does not know,
 * of an old payment or an add-on switched off, is spelled out from its id.
 */
export function usePaymentMethodLabel(): (gateway: string) => string {
  const names = useOptionalBootPayload()?.settingsSummary?.paymentMethods ?? {};
  return (gateway) => {
    if (names[gateway]) return names[gateway];
    const words = gateway.replace(/[_-]+/g, ' ').trim();
    return words ? words.charAt(0).toUpperCase() + words.slice(1) : __('Unknown method', 'minpin');
  };
}

export function paymentStatusBadge(status: PaymentStatus): { label: string; tone: BadgeTone } {
  switch (status) {
    case 'completed': return { label: __('Completed', 'minpin'), tone: 'success' };
    case 'pending': return { label: __('Pending', 'minpin'), tone: 'warning' };
    case 'processing': return { label: __('Processing', 'minpin'), tone: 'info' };
    case 'authorized': return { label: __('Money on hold', 'minpin'), tone: 'warning' };
    case 'failed': return { label: __('Failed', 'minpin'), tone: 'error' };
    case 'cancelled': return { label: __('Cancelled', 'minpin'), tone: 'neutral' };
    default: return { label: String(status), tone: 'neutral' };
  }
}

/** When the money moved: the processing time when known, else when the record was created. */
function paymentInstant(payment: PaymentEntity): string | null {
  return payment.date_processed_gmt ?? payment.date_created_gmt ?? null;
}

/** "15 May 2026, 16:00" in the site time zone; null for a missing or broken timestamp. */
function formatDateTime(iso: string | null, timeZone: string, locale: string): string | null {
  if (!iso) return null;
  const day = formatSiteLongDate(iso, timeZone, locale);
  return day === '—' ? null : `${day}, ${formatSiteTime(iso, timeZone)}`;
}

function formatDate(iso: string | null, timeZone: string, locale: string): string | null {
  if (!iso) return null;
  const day = formatSiteLongDate(iso, timeZone, locale);
  return day === '—' ? null : day;
}

export function PaymentCard({ booking, capabilities }: Props) {
  const boot = useOptionalBootPayload();
  const timeZone = boot?.env.timezone ?? 'UTC';
  const locale = boot?.env.localeBcp47 ?? 'en-US';
  const formatMoney = useMoneyFormatter();
  const paymentMethodLabel = usePaymentMethodLabel();
  const [refundPaymentId, setRefundPaymentId] = useState<number | null>(null);
  /** 'new', or the id of the record to correct. */
  const [recording, setRecording] = useState<number | 'new' | null>(null);
  const [hold, setHold] = useState<{ id: number; act: 'take' | 'release' } | null>(null);
  const openerRef = useRef<HTMLButtonElement | null>(null);

  // The dialog is mounted only while open, so its own focus trap cannot hand focus back on close:
  // return it to the button that opened it.
  useEffect(() => {
    if (refundPaymentId === null && recording === null && hold === null && openerRef.current) {
      openerRef.current.focus();
      openerRef.current = null;
    }
  }, [refundPaymentId, recording, hold]);

  if (!canSeePayments(capabilities)) return null;

  const currency = booking.currency;
  const reservations = booking.reservations ?? [];
  const payments = booking.payments ?? [];
  const refunds = booking.refunds ?? [];
  const summary = summarizeBookingPayments(booking);
  const money = (cents: number) => <MoneyDisplay amount={centsToAmount(cents)} currency={currency} />;
  const mayRecord = Boolean(capabilities.manage_payments) && booking.status !== 'draft';
  const wrongRecord = payments.find((p) => p.id === recording) ?? null;
  const heldPayment = payments.find((p) => p.id === hold?.id && p.status === 'authorized') ?? null;
  const refundTarget = payments.find((p) => p.id === refundPaymentId) ?? null;

  return (
    <div className="pay-card" data-testid="payment-card">
      <dl className="pay-card__lines">
        {reservations.map((r) => {
          const name = r.service_name || sprintf(__('Service #%d', 'minpin'), r.service_id);
          const minutes = reservationMinutes(r);
          return (
            <div key={r.id} className="pay-card__line pay-card__line--item" data-testid="payment-line-reservation">
              <dt>{minutes ? `${name} · ${formatMinutes(minutes)}` : name}</dt>
              <dd><MoneyDisplay amount={r.price} currency={r.currency || currency} /></dd>
            </div>
          );
        })}
        {summary.discountCents > 0 && (
          <div className="pay-card__line pay-card__line--item pay-card__line--muted" data-testid="payment-line-discount">
            <dt>
              {booking.coupon_code
                ? sprintf(__('Discount (%s)', 'minpin'), booking.coupon_code)
                : __('Discount', 'minpin')}
            </dt>
            <dd>−{money(summary.discountCents)}</dd>
          </div>
        )}
        {summary.taxCents > 0 && (
          <div className="pay-card__line pay-card__line--item" data-testid="payment-line-tax">
            <dt>{__('Tax', 'minpin')}</dt>
            <dd>{money(summary.taxCents)}</dd>
          </div>
        )}
        <div className="pay-card__line pay-card__line--total" data-testid="payment-line-total">
          <dt>{__('Total', 'minpin')}</dt>
          <dd>{money(summary.totalCents)}</dd>
        </div>
        <div className="pay-card__line pay-card__line--muted" data-testid="payment-line-paid">
          <dt>{__('Paid', 'minpin')}</dt>
          <dd>{money(summary.paidCents)}</dd>
        </div>
        {summary.heldCents > 0 && (
          <div className="pay-card__line pay-card__line--muted" data-testid="payment-line-held">
            <dt>{__('On hold, not paid yet', 'minpin')}</dt>
            <dd>{money(summary.heldCents)}</dd>
          </div>
        )}
        {summary.refundedCents > 0 && (
          <div className="pay-card__line pay-card__line--muted" data-testid="payment-line-refunded">
            <dt>{__('Refunded', 'minpin')}</dt>
            <dd>{money(summary.refundedCents)}</dd>
          </div>
        )}
        {summary.overpaidCents > 0 && (
          <div className="pay-card__line" data-testid="payment-line-overpaid">
            <dt>{__('Paid above the price', 'minpin')}</dt>
            <dd>{money(summary.overpaidCents)}</dd>
          </div>
        )}
      </dl>

      {capabilities.manage_bookings && <div className="pay-card__tools"><BookingCoupon booking={booking} /></div>}

      {summary.showDue && (
        <div
          className={`pay-card__due${summary.paidInFull ? ' pay-card__due--paid' : ''}`}
          data-testid="payment-due"
        >
          {summary.paidInFull ? (
            <span className="pay-card__due-label">{__('Paid in full', 'minpin')}</span>
          ) : (
            <>
              <span className="pay-card__due-label">{__('Left to pay', 'minpin')}</span>
              <span className="pay-card__due-value">{money(summary.dueCents)}</span>
            </>
          )}
        </div>
      )}

      <div className="pay-card__head">
        <h3 className="pay-card__subhead">{__('Payments', 'minpin')}</h3>
        {mayRecord && summary.recordableCents > 0 && (
          <Button
            variant="outline"
            size="sm"
            onClick={(e: React.MouseEvent<HTMLButtonElement>) => {
              openerRef.current = e.currentTarget;
              setRecording('new');
            }}
          >
            {__('Record a payment', 'minpin')}
          </Button>
        )}
      </div>
      {payments.length === 0 ? (
        <p className="pay-card__empty">{__('No payments yet.', 'minpin')}</p>
      ) : (
        <ul className="pay-card__payments">
          {payments.map((p) => {
            const method = paymentMethodLabel(p.gateway);
            const when = formatDateTime(paymentInstant(p), timeZone, locale);
            const badge = paymentStatusBadge(p.status);
            const own = refunds.filter((r) => r.payment_id === p.id);
            return (
              <li key={p.id} className="pay-row" data-testid={`payment-row-${p.id}`}>
                <div className="pay-row__main">
                  <span className="pay-row__amount"><MoneyDisplay amount={p.amount} currency={p.currency} /></span>
                  <span className="pay-row__meta">
                    {when ? `${method} · ${when}` : method}
                    {p.gateway_url && <>{' · '}<a href={p.gateway_url}>{sprintf(__('Open in %s', 'minpin'), method)}</a></>}
                    {p.receipt_url && <>{' · '}<a href={p.receipt_url} target="_blank" rel="noopener noreferrer">{__('Receipt', 'minpin')}</a></>}
                    {p.status === 'authorized' && p.held_until_gmt && (
                      <span className="pay-row__note">
                        {sprintf(/* translators: %s: date and time. */ __('The bank holds the money until %s, then it goes back to the customer.', 'minpin'), formatDateTime(p.held_until_gmt, timeZone, locale) ?? '')}
                      </span>
                    )}
                    {p.hold_waiting && <span className="pay-row__note">{__('Sent to the bank. The result will show up here in a few minutes.', 'minpin')}</span>}
                    {p.note && <span className="pay-row__note">{p.note}</span>}
                  </span>
                  <span className="pay-row__status">
                    <Badge tone={badge.tone} withDot>{badge.label}</Badge>
                  </span>
                  {(canRefundPayment(p, refunds, Boolean(capabilities.manage_payments)) || (mayRecord && p.recorded_by_hand)) && (
                    <span className="pay-row__action">
                      {mayRecord && p.recorded_by_hand && own.length === 0 && (
                        <Button
                          variant="outline"
                          size="sm"
                          aria-label={sprintf(/* translators: %s: amount. */ __('Correct the payment of %s', 'minpin'), formatMoney(p.amount, p.currency))}
                          onClick={(e: React.MouseEvent<HTMLButtonElement>) => {
                            openerRef.current = e.currentTarget;
                            setRecording(p.id);
                          }}
                        >
                          {__('Correct', 'minpin')}
                        </Button>
                      )}
                      {canRefundPayment(p, refunds, Boolean(capabilities.manage_payments)) && (
                      <Button
                        variant="outline"
                        size="sm"
                        aria-label={sprintf(__('Refund payment of %s', 'minpin'), formatMoney(p.amount, p.currency))}
                        onClick={(e: React.MouseEvent<HTMLButtonElement>) => {
                          openerRef.current = e.currentTarget;
                          setRefundPaymentId(p.id);
                        }}
                      >
                        {__('Refund', 'minpin')}
                      </Button>
                      )}
                    </span>
                  )}
                </div>
                {p.can_settle_hold && !p.hold_waiting && capabilities.manage_payments && (
                  <div className="pay-row__hold">
                    {(['release', 'take'] as const).map((act) => (
                      <Button
                        key={act}
                        variant={act === 'take' ? 'primary' : 'outline'}
                        size="sm"
                        onClick={(e: React.MouseEvent<HTMLButtonElement>) => {
                          openerRef.current = e.currentTarget;
                          setHold({ id: p.id, act });
                        }}
                      >
                        {act === 'take' ? __('Take the money', 'minpin') : __('Release', 'minpin')}
                      </Button>
                    ))}
                  </div>
                )}
                {own.length > 0 && (
                  <ul className="pay-row__refunds">
                    {own.map((r) => (
                      <li key={r.id} className="pay-row__refund" data-testid={`refund-row-${r.id}`}>
                        {refundLine(r, formatMoney(r.amount, r.currency), timeZone, locale)}
                      </li>
                    ))}
                  </ul>
                )}
              </li>
            );
          })}
        </ul>
      )}

      {(recording === 'new' || wrongRecord) && (
        <RecordPaymentDialog
          bookingId={booking.id}
          currency={currency}
          maxCents={summary.recordableCents + (wrongRecord ? moneyToCents(wrongRecord.amount) : 0)}
          wrong={wrongRecord}
          methodLabel={paymentMethodLabel}
          onClose={() => setRecording(null)}
        />
      )}

      {hold && heldPayment && (
        <HoldDialog payment={heldPayment} act={hold.act} methodLabel={paymentMethodLabel(heldPayment.gateway)} onClose={() => setHold(null)} />
      )}

      {refundTarget && (
        <RefundDialog
          bookingId={booking.id}
          payment={refundTarget}
          remainderCents={refundableCents(refundTarget, refunds)}
          methodLabel={paymentMethodLabel(refundTarget.gateway)}
          paidOn={formatDate(paymentInstant(refundTarget), timeZone, locale)}
          isLastMoney={summary.paidCents - summary.refundedCents <= refundableCents(refundTarget, refunds)}
          bookingStatus={booking.status}
          onClose={() => setRefundPaymentId(null)}
        />
      )}
    </div>
  );
}

/** "Refunded $10.00 · reason · 16 May 2026"; a refund still pending or failed says so instead. */
function refundLine(refund: RefundEntity, amount: string, timeZone: string, locale: string): string {
  const head = refund.status === 'completed'
    ? sprintf(__('Refunded %s', 'minpin'), amount)
    : refund.status === 'pending'
      ? sprintf(__('Refund pending %s', 'minpin'), amount)
      : sprintf(__('Refund failed %s', 'minpin'), amount);
  const date = formatDate(refund.date_completed_gmt ?? refund.date_created_gmt ?? null, timeZone, locale);
  return [head, refund.reason?.trim(), date].filter(Boolean).join(' · ');
}
