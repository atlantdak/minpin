// "Change the currency to Euro (€)?" (prototype dialogHTML type `currency`):
// asked before a new currency is saved while bookings exist (or their number
// is unknown). Nothing is converted — the dialog says so with a real example.
import * as React from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Dialog } from '@web/components/overlay/Dialog';
import { IconInfo } from '@web/components/ui/Icons';

export interface CurrencyChangeDialogProps {
  open: boolean;
  /** The new currency. */
  code: string;
  name: string;
  symbol: string;
  /** The saved currency code, the one existing bookings stay in. */
  oldCode: string;
  /** 35 in the saved and in the new format ("$35.00", "€35.00"). */
  exampleBefore: string;
  exampleAfter: string;
  /** Existing bookings, or null when unknown. */
  bookingCount: number | null;
  onCancel: () => void;
  onConfirm: () => void;
}

/** "…show <b>€</b> from now on" — the part in <b></b> is set in bold. */
export function withBold(text: string): React.ReactNode {
  return text.split(/<b>(.*?)<\/b>/).map((part, i) => (i % 2 === 1 ? <b key={i}>{part}</b> : part));
}

export function CurrencyChangeDialog({
  open,
  code,
  name,
  symbol,
  oldCode,
  exampleBefore,
  exampleAfter,
  bookingCount,
  onCancel,
  onConfirm,
}: CurrencyChangeDialogProps) {
  const bookings =
    bookingCount === null
      ? sprintf(
          /* translators: %s: the currency code existing bookings were made in. */
          __('<b>Existing bookings stay in %s</b> with their original amounts.', 'minpin'),
          oldCode,
        )
      : sprintf(
          /* translators: 1: number of existing bookings, 2: the currency code they were made in. */
          _n(
            'Your <b>%1$d existing booking stays in %2$s</b> with its original amount.',
            'Your <b>%1$d existing bookings stay in %2$s</b> with their original amounts.',
            bookingCount,
            'minpin',
          ),
          bookingCount,
          oldCode,
        );
  return (
    <Dialog
      open={open}
      onClose={onCancel}
      size="sm"
      icon={<IconInfo size={18} />}
      tone="info"
      showClose={false}
      /* translators: 1: currency name, 2: currency symbol. */
      title={sprintf(__('Change the currency to %1$s (%2$s)?', 'minpin'), name, symbol)}
      footer={
        <>
          <button type="button" className="btn btn--outline" onClick={onCancel}>
            {__('Cancel', 'minpin')}
          </button>
          <button type="button" className="btn btn--primary" onClick={onConfirm}>
            {sprintf(/* translators: %s: currency code, e.g. EUR. */ __('Change to %s', 'minpin'), code)}
          </button>
        </>
      }
    >
      <ul className="set-dlg-list">
        <li>
          {withBold(
            sprintf(
              /* translators: 1: new currency symbol, 2: an amount in the old currency, 3: the same number in the new one. */
              __(
                'Service prices, the booking form and emails will show <b>%1$s</b> from now on. The numbers stay the same — %2$s becomes %3$s, nothing is converted.',
                'minpin',
              ),
              symbol,
              exampleBefore,
              exampleAfter,
            ),
          )}
        </li>
        <li>{withBold(bookings)}</li>
      </ul>
    </Dialog>
  );
}
