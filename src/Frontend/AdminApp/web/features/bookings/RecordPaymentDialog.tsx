import React, { useRef, useState } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { Dialog } from '@web/components/overlay/Dialog';
import { Button } from '@web/components/ui/Button';
import { useMoneyFormatter } from '@web/components/ui/MoneyDisplay';
import { useOptionalBootPayload } from '@web/providers/BootProvider';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { useCancelPaymentRecord, useRecordPayment } from '@/features/bookings/useRecordPayment';
import type { ApiError } from '@core/api/restClient';
import { centsToAmount, parseMoneyToCents } from '@core/format/money';
import { utcIsoToSiteWallTime } from '@core/time/siteTime';
import type { PaymentEntity } from '@core/schemas/payment.schema';
import { currencyPrefix } from './RefundDialog';

/** Money received outside the site: OfflinePayments::RECORDED. */
const METHODS = ['cash', 'card_on_site', 'bank_transfer'];

interface Props {
  bookingId: number;
  currency: string;
  /** The most that can be recorded, in cents. */
  maxCents: number;
  /** The wrong record to correct; without it a new payment is recorded. */
  wrong?: PaymentEntity | null;
  methodLabel: (gateway: string) => string;
  onClose: () => void;
}

export function RecordPaymentDialog({ bookingId, currency, maxCents, wrong, methodLabel, onClose }: Props) {
  const boot = useOptionalBootPayload();
  const timeZone = boot?.env.timezone ?? 'UTC';
  const formatMoney = useMoneyFormatter();
  const { addNotice } = useAppNotices();
  const record = useRecordPayment(bookingId);
  const cancelRecord = useCancelPaymentRecord();

  const today = utcIsoToSiteWallTime(new Date().toISOString(), timeZone).date;
  const wrongDate = wrong?.date_processed_gmt ?? wrong?.date_created_gmt;
  const [amount, setAmount] = useState(wrong ? wrong.amount : centsToAmount(maxCents));
  const [method, setMethod] = useState(wrong && METHODS.includes(wrong.gateway) ? wrong.gateway : METHODS[0]);
  const [paidOn, setPaidOn] = useState(wrongDate ? utcIsoToSiteWallTime(wrongDate, timeZone).date : today);
  const [note, setNote] = useState(wrong?.note ?? '');
  const [amountError, setAmountError] = useState<string | null>(null);
  const [dateError, setDateError] = useState<string | null>(null);
  const [formError, setFormError] = useState<string | null>(null);
  const amountRef = useRef<HTMLInputElement>(null);
  const dateRef = useRef<HTMLInputElement>(null);
  /** A second click lands before isPending re-renders. */
  const busyRef = useRef(false);

  const busy = record.isPending || cancelRecord.isPending;
  const money = (cents: number) => formatMoney(centsToAmount(cents), currency);
  const formId = `record-payment-${bookingId}`;

  function close() {
    if (!busyRef.current) onClose();
  }

  function amountProblem(cents: number | null): string | null {
    if (cents === null) return __('Enter the amount as a number, for example 10.00.', 'minpin');
    if (cents <= 0) return __('The amount must be greater than zero.', 'minpin');
    return cents > maxCents ? sprintf(/* translators: %s: amount. */ __('No more than %s is left to pay.', 'minpin'), money(maxCents)) : null;
  }

  async function run(work: () => Promise<unknown>, done: string) {
    if (busyRef.current) return;
    busyRef.current = true;
    setFormError(null);
    try {
      await work();
      busyRef.current = false;
      addNotice({ status: 'success', content: done });
      onClose();
    } catch (err) {
      busyRef.current = false;
      setFormError((err as ApiError).message || __('The payment was not saved. Try again.', 'minpin'));
    }
  }

  function handleSubmit(e: React.FormEvent) {
    e.preventDefault();
    const cents = parseMoneyToCents(amount);
    const wrongAmount = amountProblem(cents);
    const wrongDay = paidOn === '' || paidOn > today ? __('Choose today or an earlier day.', 'minpin') : null;
    setAmountError(wrongAmount);
    setDateError(wrongDay);
    if (wrongAmount || cents === null) {
      amountRef.current?.focus();
      return;
    }
    if (wrongDay) {
      dateRef.current?.focus();
      return;
    }
    void run(
      () => record.mutateAsync({
        amount: centsToAmount(cents),
        method,
        paid_on: paidOn,
        note: note.trim() || undefined,
        replaces: wrong?.id,
      }),
      wrong ? __('Payment corrected', 'minpin') : sprintf(/* translators: %s: amount. */ __('Payment of %s recorded', 'minpin'), money(cents)),
    );
  }

  return (
    <Dialog
      open
      onClose={close}
      title={wrong ? __('Correct the payment', 'minpin') : __('Record a payment', 'minpin')}
      size="sm"
      initialFocusRef={amountRef}
      closeOnScrim={!busy}
      footer={
        <>
          <Button variant="outline" className="refund-dialog__btn" onClick={close} disabled={busy}>
            {__('Cancel', 'minpin')}
          </Button>
          <Button type="submit" form={formId} variant="primary" className="refund-dialog__btn" loading={busy}>
            {wrong ? __('Save correction', 'minpin') : __('Record payment', 'minpin')}
          </Button>
        </>
      }
    >
      <form id={formId} className="refund-dialog record-payment" onSubmit={handleSubmit} noValidate>
        <p className="refund-dialog__help-text record-payment__lead">
          {wrong
            ? __('The wrong record stays in the list as cancelled, and this one takes its place.', 'minpin')
            : __('For money you received outside the site. Nothing is charged.', 'minpin')}
        </p>

        <div className="field">
          <label className="field__label" htmlFor={`${formId}-amount`}>{__('Amount', 'minpin')}</label>
          <div className="field__input-wrap field__input-wrap--prefix">
            <span className="field__input-prefix">{currencyPrefix(boot?.env.localeBcp47 ?? 'en-US', currency)}</span>
            <input
              ref={amountRef}
              id={`${formId}-amount`}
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
              aria-describedby={`${formId}-amount-help`}
              disabled={busy}
            />
          </div>
          {amountError
            ? <p id={`${formId}-amount-help`} className="field__error" role="alert">{amountError}</p>
            : <p id={`${formId}-amount-help`} className="field__help">{sprintf(/* translators: %s: amount. */ __('Up to %s.', 'minpin'), money(maxCents))}</p>}
        </div>

        <div className="record-payment__pair">
          <div className="field">
            <label className="field__label" htmlFor={`${formId}-method`}>{__('Method', 'minpin')}</label>
            <select
              id={`${formId}-method`}
              className="field__select"
              value={method}
              onChange={(e) => setMethod((e.target as HTMLSelectElement).value)}
              disabled={busy}
            >
              {METHODS.map((id) => <option key={id} value={id}>{methodLabel(id)}</option>)}
            </select>
          </div>
          <div className="field">
            <label className="field__label" htmlFor={`${formId}-date`}>{__('Received on', 'minpin')}</label>
            <input
              ref={dateRef}
              id={`${formId}-date`}
              type="date"
              className={`field__input${dateError ? ' field__input--error' : ''}`}
              value={paidOn}
              max={today}
              onChange={(e) => {
                setPaidOn((e.target as HTMLInputElement).value);
                setDateError(null);
              }}
              aria-invalid={dateError ? true : undefined}
              aria-describedby={dateError ? `${formId}-date-error` : undefined}
              disabled={busy}
            />
            {dateError && <p id={`${formId}-date-error`} className="field__error" role="alert">{dateError}</p>}
          </div>
        </div>

        <div className="field">
          <label className="field__label" htmlFor={`${formId}-note`}>{__('Note (optional)', 'minpin')}</label>
          <textarea
            id={`${formId}-note`}
            className="field__input"
            rows={2}
            maxLength={500}
            placeholder={__('For example, a receipt number', 'minpin')}
            value={note}
            onChange={(e) => setNote((e.target as HTMLTextAreaElement).value)}
            disabled={busy}
          />
        </div>

        {wrong && (
          <p className="record-payment__never">
            {__('Was there no such payment?', 'minpin')}{' '}
            <button
              type="button"
              className="refund-dialog__link"
              onClick={() => void run(() => cancelRecord.mutateAsync(wrong.id), __('Payment record cancelled', 'minpin'))}
              disabled={busy}
            >
              {__('Cancel the record', 'minpin')}
            </button>
          </p>
        )}

        {formError && <p className="refund-dialog__error" role="alert">{formError}</p>}
      </form>
    </Dialog>
  );
}
