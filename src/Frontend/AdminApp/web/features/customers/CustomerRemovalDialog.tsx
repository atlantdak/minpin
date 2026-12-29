// Erasing the personal data of a customer, and deleting the customer. One dialog for both: when
// deleting is refused, erasing is what it offers instead.
import React, { useEffect, useRef } from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import { useDeleteCustomer } from '@core/queries/useCustomers';
import type { CustomerEntity } from '@core/schemas/customers.schema';
import { useBookings } from '@/features/bookings/booking-queries';
import { SCHEDULED_STATUSES } from '@web/features/bookings/filters/bookingPresets';
import { Dialog } from '@web/components/overlay/Dialog';
import { Button } from '@web/components/ui/Button';
import { IconAlertCircle, IconAlertTriangle } from '@web/components/ui/Icons';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { useRestClient } from '@web/providers/RestClientProvider';

export type RemovalMode = 'erase' | 'delete';

interface Props {
  customer: CustomerEntity;
  mode: RemovalMode;
  onModeChange: (mode: RemovalMode) => void;
  onClose: () => void;
  onDeleted: () => void;
}

/** Mounted while open. */
export function CustomerRemovalDialog({ customer, mode, onModeChange, onClose, onDeleted }: Props) {
  const remove = useDeleteCustomer(useRestClient());
  const { addNotice } = useAppNotices();
  const cancelRef = useRef<HTMLButtonElement>(null);
  const confirmRef = useRef<HTMLButtonElement>(null);

  const isDelete = mode === 'delete';
  const refused = isDelete ? customer.removal?.delete_refused ?? null : null;
  // Fresh from the answer, or known from an earlier attempt.
  const failedAddons = isDelete ? [] : remove.data?.failed_addons ?? (customer.is_erased ? customer.removal?.failed_addons ?? [] : []);
  const isPartial = failedAddons.length > 0;

  const from = useRef(new Date().toISOString().replace(/\.\d{3}Z$/, 'Z'));
  const asksUpcoming = !isDelete && !customer.is_erased && !isPartial;
  const upcoming = useBookings(
    { customer_id: customer.id, status: [...SCHEDULED_STATUSES], slot_from: from.current, per_page: 1 },
    { enabled: asksUpcoming },
  );
  const visits = upcoming.data?.totalItems ?? 0;

  // The pressed button was disabled while waiting and lost the focus; the way on is in it.
  const isAnswered = remove.isSuccess || remove.isError;
  useEffect(() => {
    if (isAnswered) confirmRef.current?.focus();
  }, [isAnswered, remove.submittedAt]);

  // "Erase instead" goes away together with the refusal it was pressed in.
  useEffect(() => cancelRef.current?.focus(), [mode]);

  const close = () => {
    if (!remove.isPending) onClose();
  };

  const confirm = () => {
    remove.mutate({ id: customer.id, force: isDelete }, {
      onSuccess: (answer) => {
        if (isDelete) {
          addNotice('success', __('Customer deleted', 'minpin'));
          onDeleted();
        } else if ((answer.failed_addons ?? []).length === 0) {
          addNotice('success', __('Personal data erased', 'minpin'));
          onClose();
        }
      },
    });
  };

  let title = customer.is_erased ? __('Delete this customer?', 'minpin') : sprintf(/* translators: %s: customer name. */ __('Delete %s?', 'minpin'), customer.name);
  if (refused) title = __('This customer can’t be deleted', 'minpin');
  else if (isPartial) title = __('Not everything was erased', 'minpin');
  else if (!isDelete) title = sprintf(/* translators: %s: customer name. */ __('Erase personal data of %s?', 'minpin'), customer.name);

  const isRetry = isPartial || remove.isError;
  let confirmLabel = isDelete ? __('Delete customer', 'minpin') : __('Erase data', 'minpin');
  if (isRetry) confirmLabel = __('Retry', 'minpin');

  const cancel = (
    <Button ref={cancelRef} variant="outline" disabled={remove.isPending} onClick={onClose}>
      {isPartial || refused ? __('Close', 'minpin') : __('Cancel', 'minpin')}
    </Button>
  );

  return (
    <Dialog
      open
      onClose={close}
      title={title}
      initialFocusRef={cancelRef}
      icon={<IconAlertTriangle size={18} />}
      tone={isPartial || refused ? 'warning' : 'error'}
      showClose={false}
      description={isPartial || refused ? undefined : __('This action cannot be undone.', 'minpin')}
      footer={refused ? (
        <>
          {cancel}
          {!customer.is_erased && (
            <Button onClick={() => { remove.reset(); onModeChange('erase'); }}>{__('Erase personal data instead…', 'minpin')}</Button>
          )}
        </>
      ) : (
        <>
          {cancel}
          <Button
            ref={confirmRef}
            variant={isPartial ? 'primary' : 'danger'}
            loading={remove.isPending}
            disabled={asksUpcoming && upcoming.isLoading}
            onClick={confirm}
          >
            {confirmLabel}
          </Button>
        </>
      )}
    >
      <div className="cat-removal">
        {remove.isError && !refused && (
          <p className="set-note set-note--error" role="alert">
            <IconAlertCircle size={16} />
            <span>{remove.error.message} {__('Some data may already be erased. It is safe to try again.', 'minpin')}</span>
          </p>
        )}
        {refused ? <Refused code={refused} isErased={customer.is_erased} /> : null}
        {isPartial ? (
          <>
            <p>{__('The name, contacts and notes are erased, on the card and in all bookings.', 'minpin')}</p>
            <p className="set-note set-note--warn" role="alert">
              <IconAlertTriangle size={16} />
              <span>{sprintf(/* translators: %s: names of add-ons. */ __('These add-ons still keep their data about this person: %s.', 'minpin'), failedAddons.join(', '))}</span>
            </p>
            <p>{__('Try again. If it does not help, check that the add-on works, then come back to this card.', 'minpin')}</p>
          </>
        ) : null}
        {!refused && !isPartial ? (
          <>
            {asksUpcoming && visits > 0 && (
              <p className="set-note set-note--warn">
                <IconAlertTriangle size={16} />
                <span>
                  {sprintf(
                    /* translators: %d: number of bookings. */
                    _n(
                      'There is %d upcoming booking. It stays in the schedule without a name and contacts: you won’t be able to reach this person, and they won’t get emails or reminders.',
                      'There are %d upcoming bookings. They stay in the schedule without a name and contacts: you won’t be able to reach this person, and they won’t get emails or reminders.',
                      visits,
                      'minpin',
                    ),
                    visits,
                  )}
                </span>
              </p>
            )}
            {asksUpcoming && upcoming.isError && (
              <p className="set-note set-note--warn">
                <IconAlertTriangle size={16} />
                <span>{__('Couldn’t check for upcoming bookings. If there are any, you won’t be able to reach this person about them.', 'minpin')}</span>
              </p>
            )}
            <section>
              <h3>{__('Will be gone', 'minpin')}</h3>
              <ul>
                {isDelete && <li>{__('The customer’s card', 'minpin')}</li>}
                {!customer.is_erased && <li>{__('Name, email, phone and notes, on the card and in all bookings', 'minpin')}</li>}
                <li>{__('What add-ons keep about them, such as messages, answers in the booking form and the name on invoices', 'minpin')}</li>
              </ul>
            </section>
            <section>
              <h3>{__('Will stay', 'minpin')}</h3>
              <ul>
                <li>{isDelete
                  ? __('Bookings and invoice numbers, for your records: without a name and not tied to a customer', 'minpin')
                  : __('Bookings, payments and invoice numbers, for your records: without a name', 'minpin')}</li>
                {customer.wp_user_id ? <li>{__('The person’s WordPress account: it is deleted on the WordPress Users screen', 'minpin')}</li> : null}
              </ul>
            </section>
          </>
        ) : null}
      </div>
    </Dialog>
  );
}

function Refused({ code, isErased }: { code: string; isErased: boolean }) {
  if (code === 'minpin_customer_has_bookings') {
    return <p>{__('There are pending or confirmed bookings. Cancel or complete them first, then delete the customer.', 'minpin')}</p>;
  }
  return (
    <>
      <p>{__('There are payments, and they have to be kept for accounting.', 'minpin')}</p>
      <p>{isErased
        ? __('The personal data is already erased.', 'minpin')
        : __('You can erase the personal data instead: the payments and bookings stay, without a name.', 'minpin')}</p>
    </>
  );
}
