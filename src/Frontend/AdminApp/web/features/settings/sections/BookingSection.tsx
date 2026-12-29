// The Booking section (prototype secBooking): the cards in the order of the
// REST description — confirmation, online cancelling, time slots, prices, date
// and time; a section with nothing of its own (online cancelling, an add-on's)
// is a generic card. Before a new currency is saved while bookings exist, it
// asks; after a save, the rest of the admin shows money, dates and the time
// zone the new way at once.
import * as React from 'react';
import { useEffect, useRef, useState } from 'react';
import { __ } from '@wordpress/i18n';
import type { SettingsValues } from '@core/schemas/settings.schema';
import { formatMoney } from '@core/format/money';
import { useBookings } from '@/features/bookings/booking-queries';
import { useCan } from '@web/capabilities/useCan';
import { useUpdateBoot } from '@web/providers/BootProvider';
import { GenericCard, type FieldContext } from '../GenericSection';
import type { SectionBodyProps } from '../sectionRegistry';
import { ConfirmationCard } from './booking/ConfirmationCard';
import { TimeSlotsCard } from './booking/TimeSlotsCard';
import { PricesCard } from './booking/PricesCard';
import { CurrencyChangeDialog } from './booking/CurrencyChangeDialog';
import { DateTimeCard } from './booking/DateTimeCard';
import { summaryFromBookingValues, toBootTimezone } from '../lib/bootSync';
import { currencyInfo, moneyFormatOf } from './booking/currencyNames';

interface CurrencyQuestion {
  resolve: (ok: boolean) => void;
  draft: SettingsValues;
}

/** Existing bookings, or null when unknown: no right to read them, not loaded, or failed. */
function useBookingCount(): number | null {
  const canRead = useCan('minpin_read_bookings');
  const query = useBookings({ per_page: 1 }, { enabled: canRead });
  if (!canRead || query.isError || !query.data) return null;
  return query.data.totalItems;
}

export function BookingSection({ group, base, draft, setValue, touch, errors, hooks }: SectionBodyProps) {
  const bookingCount = useBookingCount();
  const [stepOther, setStepOther] = useState(false);
  const [formatCustom, setFormatCustom] = useState<Record<string, boolean>>({});
  const updateBoot = useUpdateBoot();
  const [question, setQuestion] = useState<CurrencyQuestion | null>(null);

  // The save hooks are registered once and read the latest values from here.
  const latest = useRef({ bookingCount, group, updateBoot });
  latest.current = { bookingCount, group, updateBoot };
  const pending = useRef<CurrencyQuestion | null>(null);
  pending.current = question;

  useEffect(() => {
    hooks.setBeforeSave((changed, draftNow) => {
      const count = latest.current.bookingCount;
      if (!changed.includes('currency') || count === 0) return Promise.resolve(true);
      return new Promise<boolean>((resolve) => setQuestion({ resolve, draft: draftNow }));
    });
    hooks.setAfterSave((saved, changed) => {
      // `saved` is what the server holds (after a partial save — re-read), so an
      // unsaved key never reaches the boot payload.
      const { group: groupNow, updateBoot: update } = latest.current;
      update({
        settingsSummary: summaryFromBookingValues(saved, groupNow),
        ...(typeof saved.timezone === 'string' ? { env: { timezone: toBootTimezone(saved.timezone) } } : {}),
      });
      return changed.includes('currency') ? __('Prices across the admin now use the new currency.', 'minpin') : undefined;
    });
    hooks.setOnReset(() => {
      setStepOther(false);
      setFormatCustom({});
    });
    return () => {
      hooks.setBeforeSave(null);
      hooks.setAfterSave(null);
      hooks.setOnReset(null);
      // A question left open when the section goes away is a "no".
      pending.current?.resolve(false);
    };
  }, [hooks]);

  const answer = (ok: boolean) => {
    question?.resolve(ok);
    setQuestion(null);
  };

  const ctx: FieldContext = { base, draft, setValue, touch, errors, idPrefix: `set-${group.id}` };
  const asked = question ? currencyInfo(group, String(question.draft.currency ?? '')) : null;

  return (
    <>
      {group.sections.map((section) => {
        switch (section.id) {
          case 'confirmation':
            return <ConfirmationCard key={section.id} section={section} ctx={ctx} />;
          case 'slots':
            return (
              <TimeSlotsCard key={section.id} section={section} ctx={ctx} stepOther={stepOther} setStepOther={setStepOther} />
            );
          case 'money':
            return <PricesCard key={section.id} section={section} group={group} ctx={ctx} bookingCount={bookingCount} />;
          case 'site':
            return (
              <DateTimeCard
                key={section.id}
                section={section}
                ctx={ctx}
                custom={formatCustom}
                setCustom={(key, open) => setFormatCustom((prev) => ({ ...prev, [key]: open }))}
              />
            );
          default:
            return <GenericCard key={section.id} section={section} ctx={ctx} />;
        }
      })}
      <CurrencyChangeDialog
        open={question !== null}
        code={asked?.code ?? ''}
        name={asked?.name ?? ''}
        symbol={asked?.symbol ?? ''}
        oldCode={String(base.currency ?? '')}
        exampleBefore={formatMoney(35, moneyFormatOf(group, base))}
        exampleAfter={question ? formatMoney(35, moneyFormatOf(group, question.draft)) : ''}
        bookingCount={bookingCount}
        onCancel={() => answer(false)}
        onConfirm={() => answer(true)}
      />
    </>
  );
}
