// Takes money held on the customer's card, in full or in part, or gives it back.
import React, { useRef, useState } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { Dialog } from '@web/components/overlay/Dialog';
import { Button } from '@web/components/ui/Button';
import { useMoneyFormatter } from '@web/components/ui/MoneyDisplay';
import { useOptionalBootPayload } from '@web/providers/BootProvider';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { useSettleHold } from '@/features/bookings/useRecordPayment';
import type { ApiError } from '@core/api/restClient';
import { centsToAmount, moneyToCents, parseMoneyToCents } from '@core/format/money';
import type { PaymentEntity } from '@core/schemas/payment.schema';
import { currencyPrefix } from './RefundDialog';

interface Props {
  payment: PaymentEntity;
  act: 'take' | 'release';
  methodLabel: string;
  onClose: () => void;
}

export function HoldDialog({ payment, act, methodLabel, onClose }: Props) {
  const locale = useOptionalBootPayload()?.env.localeBcp47 ?? 'en-US';
  const formatMoney = useMoneyFormatter();
  const { addNotice } = useAppNotices();
  const { mutateAsync, isPending } = useSettleHold(payment.id);
  const heldCents = moneyToCents(payment.amount);
  const held = formatMoney(payment.amount, payment.currency);
  const [amount, setAmount] = useState(() => centsToAmount(heldCents));
  const [amountError, setAmountError] = useState<string | null>(null);
  const [formError, setFormError] = useState<string | null>(null);
  const amountRef = useRef<HTMLInputElement>(null);
  /** A second click lands before isPending re-renders. */
  const busyRef = useRef(false);
  const formId = `hold-dialog-${payment.id}`;
  const cents = parseMoneyToCents(amount);
  const isTake = act === 'take';
  const isPart = isTake && cents !== null && cents > 0 && cents < heldCents;

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault();
    if (busyRef.current) return;
    if (isTake && (cents === null || cents <= 0 || cents > heldCents)) {
      setAmountError(sprintf(/* translators: %s: amount. */ __('Enter an amount up to %s.', 'minpin'), held));
      amountRef.current?.focus();
      return;
    }
    busyRef.current = true;
    setFormError(null);
    try {
      const after = await mutateAsync(isTake ? centsToAmount(cents as number) : null);
      addNotice(after.status === 'authorized'
        ? { status: 'info', content: __('Sent to the bank. The result will show up here in a few minutes.', 'minpin') }
        : { status: 'success', content: isTake ? __('The money was taken', 'minpin') : __('The money was released', 'minpin') });
      onClose();
    } catch (err) {
      setFormError((err as ApiError).message || __('It did not work. Please try again.', 'minpin'));
    } finally {
      busyRef.current = false;
    }
  }

  const close = () => { if (!isPending) onClose(); };

  return (
    <Dialog
      open
      onClose={close}
      title={isTake ? __('Take the held money', 'minpin') : __('Release the held money', 'minpin')}
      size="sm"
      initialFocusRef={isTake ? amountRef : undefined}
      closeOnScrim={!isPending}
      footer={
        <>
          <Button variant="outline" className="refund-dialog__btn" onClick={close} disabled={isPending}>{__('Cancel', 'minpin')}</Button>
          <Button type="submit" form={formId} variant={isTake ? 'primary' : 'danger'} className="refund-dialog__btn" loading={isPending}>
            {isTake
              ? sprintf(/* translators: %s: amount. */ __('Take %s', 'minpin'), formatMoney(centsToAmount(cents ?? 0), payment.currency))
              : sprintf(/* translators: %s: amount. */ __('Release %s', 'minpin'), held)}
          </Button>
        </>
      }
    >
      <form id={formId} className="refund-dialog" onSubmit={(e) => void handleSubmit(e)} noValidate>
        <dl className="refund-dialog__summary">
          <div>
            <dt>{__('On hold', 'minpin')}</dt>
            <dd>{held} · {methodLabel}</dd>
          </div>
        </dl>
        {isTake ? (
          <div className="field">
            <label className="field__label" htmlFor={`${formId}-amount`}>{__('Amount to take', 'minpin')}</label>
            <div className="field__input-wrap field__input-wrap--prefix">
              <span className="field__input-prefix">{currencyPrefix(locale, payment.currency)}</span>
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
                aria-describedby={`${formId}-help`}
                disabled={isPending}
              />
            </div>
            <p id={`${formId}-help`} className={amountError ? 'field__error' : 'field__help'} role={amountError ? 'alert' : undefined}>
              {amountError ?? (isPart
                ? sprintf(/* translators: %s: amount. */ __('The other %s goes back to the customer. It cannot be taken later.', 'minpin'), formatMoney(centsToAmount(heldCents - (cents as number)), payment.currency))
                : __('You can take less: the rest goes back to the customer.', 'minpin'))}
            </p>
          </div>
        ) : (
          <p className="refund-dialog__help-text">
            {__('The customer gets all of it back. The booking stays as it is.', 'minpin')}
          </p>
        )}
        {formError && <p className="refund-dialog__error" role="alert">{formError}</p>}
      </form>
    </Dialog>
  );
}
