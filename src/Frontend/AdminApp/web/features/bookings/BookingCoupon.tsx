import React, { useEffect, useRef, useState } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { Button } from '@web/components/ui/Button';
import { useMoneyFormatter } from '@web/components/ui/MoneyDisplay';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { useUpdateBooking } from '@/features/bookings/useUpdateBooking';
import { moneyToCents } from '@core/format/money';
import type { BookingEntity, BookingStatus } from '@core/schemas/booking.schema';

/** BookingCouponLocker: the price of a finished booking does not change; a cancelled one owes nothing. */
const CHANGEABLE: ReadonlySet<BookingStatus> = new Set<BookingStatus>(['draft', 'pending', 'on-hold', 'confirmed']);

/** Puts a coupon on a booking that already exists, changes it or takes it off. The server counts the new price. */
export function BookingCoupon({ booking }: { booking: BookingEntity }) {
  const current = booking.coupon_code ?? '';
  const [open, setOpen] = useState(false);
  const [code, setCode] = useState(current);
  const [error, setError] = useState<string | null>(null);
  const busyRef = useRef(false);
  const buttonRef = useRef<HTMLButtonElement>(null);
  const inputRef = useRef<HTMLInputElement>(null);
  const wasOpen = useRef(false);
  const { mutateAsync, isPending } = useUpdateBooking(booking.id);
  const { addNotice } = useAppNotices();
  const formatMoney = useMoneyFormatter();
  const id = `booking-${booking.id}-coupon`;

  useEffect(() => {
    if (open) inputRef.current?.focus();
    else if (wasOpen.current) buttonRef.current?.focus();
    wasOpen.current = open;
  }, [open]);

  if (!CHANGEABLE.has(booking.status)) return null;

  if (!open) {
    return (
      <Button ref={buttonRef} variant="outline" size="sm" onClick={() => { setCode(current); setError(null); setOpen(true); }}>
        {current ? __('Change coupon', 'minpin') : __('Add a coupon', 'minpin')}
      </Button>
    );
  }

  async function save(next: string) {
    if (busyRef.current) return;
    if (next !== '' && next.toUpperCase() === current.toUpperCase()) {
      setOpen(false);
      return;
    }
    busyRef.current = true;
    setError(null);
    try {
      const totals = (await mutateAsync({ coupon_code: next }) as Partial<BookingEntity>)?.totals;
      setOpen(false);
      addNotice(next !== '' && totals && moneyToCents(totals.discount) === 0
        ? { status: 'warning', content: __('The coupon is saved, but it gives no discount on these visits.', 'minpin') }
        : {
            status: 'success',
            /* translators: %s: amount. */
            content: totals ? sprintf(__('The new price is %s', 'minpin'), formatMoney(totals.total, booking.currency)) : __('Coupon saved', 'minpin'),
          });
    } catch (err) {
      setError((err as Error).message || __('The coupon was not saved. Try again.', 'minpin'));
    } finally {
      busyRef.current = false;
    }
  }

  return (
    <form
      className="pay-coupon"
      onSubmit={(e) => {
        e.preventDefault();
        if (code.trim() !== '') void save(code.trim());
      }}
    >
      <label className="field__label" htmlFor={id}>{__('Coupon code', 'minpin')}</label>
      <div className="pay-coupon__row">
        <input
          id={id}
          type="text"
          className="bk-input"
          autoComplete="off"
          autoCapitalize="characters"
          value={code}
          onChange={(e) => { setCode((e.target as HTMLInputElement).value); setError(null); }}
          aria-invalid={error ? true : undefined}
          aria-describedby={error ? `${id}-error` : `${id}-help`}
          disabled={isPending}
          ref={inputRef}
        />
        <Button variant="outline" size="sm" onClick={() => setOpen(false)} disabled={isPending}>{__('Cancel', 'minpin')}</Button>
        <Button type="submit" variant="primary" size="sm" disabled={code.trim() === ''} loading={isPending}>{__('Apply', 'minpin')}</Button>
      </div>
      {error
        ? <p id={`${id}-error`} className="field__error" role="alert">{error}</p>
        : <p id={`${id}-help`} className="field__help">{__('The price is counted again. Money already received stays as it is.', 'minpin')}</p>}
      {current && (
        <button type="button" className="refund-dialog__link pay-coupon__remove" onClick={() => void save('')} disabled={isPending}>
          {sprintf(/* translators: %s: coupon code. */ __('Remove %s', 'minpin'), current)}
        </button>
      )}
    </form>
  );
}
