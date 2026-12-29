// src/Frontend/AdminApp/web/features/bookings/RefundDialog.tsx
//
// "Refund payment" (Stage 2, Task 11; compacted in Bookings round 2, Task 7): the shared Dialog
// (a bottom sheet on phone) opened from a payment row of the Payment card. Replaces the inline
// RefundForm.
//
// Kept from the inline form: POST /refunds through useCreateRefund (one Idempotency-Key per submit,
// reused on minpin_idempotency_in_progress retries), the "Processing refund…" notice, the success
// toast and the synchronous double-submit guard.
// Changed: every server error stays inside the dialog — the amount errors under the Amount field,
// anything else (a gateway failure, a lost connection) above the buttons. Round 2: a compact
// three-column payment summary replaces the description sentence, the amount field carries a
// currency prefix plus a "Refund in full" shortcut, and offline gateways get a reminder that the
// money isn't moved automatically.

import React, { useRef, useState } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { Dialog } from '@web/components/overlay/Dialog';
import { Button } from '@web/components/ui/Button';
import { IconInfo } from '@web/components/ui/Icons';
import { useMoneyFormatter } from '@web/components/ui/MoneyDisplay';
import { useOptionalBootPayload } from '@web/providers/BootProvider';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { useCreateRefund } from '@/features/bookings/useCreateRefund';
import { handleApiError } from '@core/errors';
import type { ApiError } from '@core/api/restClient';
import { centsToAmount, parseMoneyToCents } from '@core/format/money';
import type { PaymentEntity } from '@core/schemas/payment.schema';

interface Props {
  bookingId: number;
  payment: PaymentEntity;
  /** Still refundable on this payment, in cents: its amount minus completed and pending refunds. */
  remainderCents: number;
  /** "Cash", "Stripe"… */
  methodLabel: string;
  /** "15 May 2026" in the site time zone, or null when the payment carries no date. */
  paidOn: string | null;
  /** The rest of this payment is all the money the booking still has. */
  isLastMoney?: boolean;
  /** Decides what giving everything back does to the booking. */
  bookingStatus: string;
  onClose: () => void;
}

/** These become Refunded with the last money, unless the visit is to stay. */
const KEEPABLE = ['confirmed', 'completed', 'no_show'];

type AmountCheck = { cents: number; error: null } | { cents: null; error: string };

/** The bare currency symbol/code for the amount field's prefix (e.g. "$", "US$", "CHF") — a field
 * affordance, not a formatted amount, so it comes from Intl directly rather than the site's money
 * formatter. Falls back to the currency code itself if Intl doesn't recognise it. */
export function currencyPrefix(locale: string, currency: string): string {
  try {
    const part = new Intl.NumberFormat(locale, { style: 'currency', currency, currencyDisplay: 'narrowSymbol' }).formatToParts(0)
      .find((p) => p.type === 'currency');
    return part?.value ?? currency;
  } catch {
    return currency;
  }
}

export function RefundDialog({ bookingId, payment, remainderCents, methodLabel, paidOn, isLastMoney = false, bookingStatus, onClose }: Props) {
  const boot = useOptionalBootPayload();
  const locale = boot?.env.localeBcp47 ?? 'en-US';
  const formatMoney = useMoneyFormatter();
  const money = (amount: string) => formatMoney(amount, payment.currency);
  const remainder = money(centsToAmount(remainderCents));
  const prefix = currencyPrefix(locale, payment.currency);

  const [amount, setAmount] = useState(() => centsToAmount(remainderCents));
  const [reason, setReason] = useState('');
  const [keepBooking, setKeepBooking] = useState(false);
  const [amountError, setAmountError] = useState<string | null>(null);
  const [formError, setFormError] = useState<string | null>(null);
  const amountRef = useRef<HTMLInputElement>(null);
  /** Synchronous guard: a second click lands before isPending re-renders. */
  const inFlightRef = useRef(false);

  const { mutateAsync, isPending } = useCreateRefund(bookingId);
  const { addNotice } = useAppNotices();

  const formId = `refund-dialog-${payment.id}`;
  const amountId = `${formId}-amount`;
  const amountErrorId = `${formId}-amount-error`;
  const reasonId = `${formId}-reason`;

  /** "40,00" and "40.00" are the same amount; it must be more than 0 and no more than the remainder. */
  function checkAmount(value: string): AmountCheck {
    if (value.trim() === '') {
      return { cents: null, error: __('Enter the amount to refund.', 'minpin') };
    }
    const cents = parseMoneyToCents(value);
    if (cents === null) {
      return { cents: null, error: __('Enter the amount as a number, for example 10.00.', 'minpin') };
    }
    if (cents <= 0) {
      return { cents: null, error: __('The amount must be greater than zero.', 'minpin') };
    }
    if (cents > remainderCents) {
      return { cents: null, error: sprintf(__('You can refund up to %s.', 'minpin'), remainder) };
    }
    return { cents, error: null };
  }

  const current = checkAmount(amount);
  const givesBackAll = isLastMoney && current.cents === remainderCents;
  const asksAboutBooking = givesBackAll && KEEPABLE.includes(bookingStatus);
  /** Shown whenever the field doesn't already read the full remainder — empty and invalid amounts
   * included, since neither of those equals it either. */
  const showRefundInFull = current.cents !== remainderCents;
  const submitLabel = isPending
    ? __('Refunding…', 'minpin')
    : current.cents !== null
      ? sprintf(__('Refund %s', 'minpin'), money(centsToAmount(current.cents)))
      : __('Refund', 'minpin');

  // A request in flight cannot be taken back: the dialog stays until it answers.
  function close() {
    if (!isPending && !inFlightRef.current) onClose();
  }

  function refundInFull() {
    setAmount(centsToAmount(remainderCents));
    setAmountError(null);
  }

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault();
    if (inFlightRef.current) return;
    const checked = checkAmount(amount);
    if (checked.cents === null) {
      setAmountError(checked.error);
      amountRef.current?.focus();
      return;
    }
    setAmountError(null);
    setFormError(null);
    inFlightRef.current = true;
    addNotice({ status: 'info', content: __('Processing refund…', 'minpin') });

    try {
      const refund = await mutateAsync({
        payment_id: payment.id,
        amount: centsToAmount(checked.cents),
        reason: reason.trim() || undefined,
        ...(asksAboutBooking && keepBooking ? { keep_booking: true } : {}),
      });
      inFlightRef.current = false;
      addNotice({
        status: refund.status === 'completed' ? 'success' : 'info',
        content: sprintf(
          refund.status === 'completed'
            ? __('Refund of %s issued', 'minpin')
            : /* translators: %s: amount of money. */ __('Refund of %s is on its way: the payment service has not confirmed it yet.', 'minpin'),
          formatMoney(refund.amount, refund.currency),
        ),
      });
      onClose();
    } catch (err) {
      inFlightRef.current = false;
      const result = handleApiError(err as ApiError, { resource: 'refund', action: 'create' });
      const data = result.data as Record<string, unknown> | undefined;
      if (result.kind === 'minpin_refund_exceeds_remaining') {
        const remaining = data?.remaining;
        setAmountError(
          typeof remaining === 'string' || typeof remaining === 'number'
            ? sprintf(__('You can refund up to %s.', 'minpin'), money(String(remaining)))
            : result.message || __('The amount is more than can be refunded.', 'minpin'),
        );
        amountRef.current?.focus();
      } else if (result.kind === 'minpin_invalid_refund_amount') {
        setAmountError(result.message || __('Enter a valid refund amount.', 'minpin'));
        amountRef.current?.focus();
      } else {
        setFormError(result.message || __('The refund did not go through. Please try again.', 'minpin'));
      }
    }
  }

  return (
    <Dialog
      open
      onClose={close}
      title={__('Refund payment', 'minpin')}
      size="sm"
      initialFocusRef={amountRef}
      closeOnScrim={!isPending}
      footer={
        <>
          <Button variant="outline" className="refund-dialog__btn" onClick={close} disabled={isPending}>
            {__('Cancel', 'minpin')}
          </Button>
          <Button
            type="submit"
            form={formId}
            variant="danger"
            className="refund-dialog__btn"
            loading={isPending}
          >
            {submitLabel}
          </Button>
        </>
      }
    >
      <form id={formId} className="refund-dialog" onSubmit={(e) => void handleSubmit(e)} noValidate>
        <dl className="refund-dialog__summary">
          <div>
            <dt>{__('Payment', 'minpin')}</dt>
            <dd>{money(payment.amount)} · {methodLabel}</dd>
          </div>
          {paidOn && (
            <div>
              <dt>{__('Paid on', 'minpin')}</dt>
              <dd>{paidOn}</dd>
            </div>
          )}
          <div>
            <dt>{__('Can be refunded', 'minpin')}</dt>
            <dd>{remainder}</dd>
          </div>
        </dl>

        <div className="field">
          <label className="field__label" htmlFor={amountId}>{__('Amount to refund', 'minpin')}</label>
          <div className="field__input-wrap field__input-wrap--prefix">
            <span className="field__input-prefix">{prefix}</span>
            <input
              ref={amountRef}
              id={amountId}
              type="text"
              inputMode="decimal"
              autoComplete="off"
              className={`field__input${amountError ? ' field__input--error' : ''}`}
              value={amount}
              onChange={(e) => {
                setAmount((e.target as HTMLInputElement).value);
                setAmountError(null);
              }}
              aria-invalid={amountError ? true : undefined}
              aria-describedby={amountError ? amountErrorId : undefined}
              disabled={isPending}
            />
          </div>
          <div className="refund-dialog__help">
            {amountError ? (
              <p id={amountErrorId} className="field__error" role="alert">{amountError}</p>
            ) : (
              <p className="refund-dialog__help-text">{sprintf(__('Up to %s.', 'minpin'), remainder)}</p>
            )}
            {showRefundInFull && (
              <button
                type="button"
                className="refund-dialog__link"
                onClick={refundInFull}
                disabled={isPending}
              >
                {__('Refund in full', 'minpin')}
              </button>
            )}
          </div>
        </div>

        {asksAboutBooking && (
          <fieldset className="refund-dialog__booking" disabled={isPending}>
            <legend className="field__label">{__('This is everything the customer paid. What about the booking?', 'minpin')}</legend>
            <div className="rcards">
              {[
                { keep: false, title: __('Close the booking', 'minpin'), text: __('It becomes Refunded and its time is free for others.', 'minpin') },
                { keep: true, title: __('Keep the booking', 'minpin'), text: __('Nothing changes in the calendar, only the money goes back.', 'minpin') },
              ].map(({ keep, title, text }) => (
                <label className="rcard" key={String(keep)}>
                  <input type="radio" name={`${formId}-booking`} checked={keepBooking === keep} onChange={() => setKeepBooking(keep)} />
                  <span className="rcard__dot" aria-hidden="true" />
                  <span className="rcard__txt"><b>{title}</b><small>{text}</small></span>
                </label>
              ))}
            </div>
          </fieldset>
        )}
        {givesBackAll && bookingStatus === 'cancelled' && (
          <p className="refund-dialog__note">{__('This is everything the customer paid, so the booking becomes Refunded.', 'minpin')}</p>
        )}

        <div className="field">
          <label className="field__label" htmlFor={reasonId}>{__('Reason (optional)', 'minpin')}</label>
          <textarea
            id={reasonId}
            className="field__input"
            rows={3}
            placeholder={__('For example, the customer cancelled', 'minpin')}
            value={reason}
            onChange={(e) => setReason((e.target as HTMLTextAreaElement).value)}
            disabled={isPending}
          />
        </div>

        {payment.refund_by_hand && (
          <p className="refund-dialog__note">
            <IconInfo size={16} />
            <span>
              {sprintf(
                __('%s: the money isn’t returned automatically. This records the refund — give the money back to the customer yourself.', 'minpin'),
                methodLabel,
              )}
            </span>
          </p>
        )}

        {formError && <p className="refund-dialog__error" role="alert">{formError}</p>}
      </form>
    </Dialog>
  );
}
