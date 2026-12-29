// src/Frontend/AdminApp/web/features/employees/EmployeeAccountPanel.tsx
//
// "Account" panel on the employee screen: links a WordPress user to the
// employee, or removes the link (capability spec D6). The link grants that
// user this employee's booking scope, so it lives outside the employee form
// and goes through its own audited route, POST|DELETE /employees/{id}/account.
// Each action asks for confirmation; the request is sent only after Confirm.
import React, { useState } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import type { LinkableAccount } from '@core/queries/useEmployeeAccount';
import { useDebouncedValue } from '@/hooks/useDebouncedValue';
import { FormSection } from '@web/components/patterns/FormSection';
import { Dialog } from '@web/components/overlay/Dialog';
import { Combobox, type ComboboxItem } from '@web/components/ui/Combobox';
import { IconAlertTriangle } from '@web/components/ui/Icons';
import { useCan } from '@web/capabilities/useCan';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { useLinkEmployeeAccount, useLinkableAccounts, useUnlinkEmployeeAccount } from './employee-queries';

export interface EmployeeAccountPanelProps {
  employeeId: number;
  linkedUserId: number | null;
}

/** The server has already searched. */
const asFound = (_text: string, items: ComboboxItem[]) => items;
const isLongEnough = (text: string) => text.length >= 2 || /^#?\d+$/.test(text);

function accountName(account: LinkableAccount): string {
  return account.email ? `${account.name} (${account.email})` : account.name;
}

export function EmployeeAccountPanel({ employeeId, linkedUserId }: EmployeeAccountPanelProps) {
  const canAssign = useCan('minpin_assign_user_to_employee');
  const { addNotice } = useAppNotices();
  const link = useLinkEmployeeAccount();
  const unlink = useUnlinkEmployeeAccount();

  const [text, setText] = useState('');
  const [chosen, setChosen] = useState<LinkableAccount | null>(null);
  const [pending, setPending] = useState<'link' | 'unlink' | null>(null);
  const inputId = `minpin-employee-account-${employeeId}`;

  const typed = text.trim();
  const query = useDebouncedValue(typed, 250);
  // The linked account is found by its number: the employee's record has nothing else about it.
  const search = useLinkableAccounts(linkedUserId ? `#${linkedUserId}` : isLongEnough(query) ? query : '', canAssign);
  // Asked with an empty text too: the field has to say what it can be searched by.
  const byEmail = search.data?.by_email !== false;
  const found = linkedUserId || (isLongEnough(typed) && query === typed) ? search.data?.items ?? [] : [];
  const linked = linkedUserId ? found.find(({ id }) => id === linkedUserId) : undefined;
  const linkedName = linked ? accountName(linked) : sprintf(/* translators: %d: WordPress user ID. */ __('WordPress user #%d', 'minpin'), linkedUserId ?? 0);
  const busy = link.isPending || unlink.isPending;

  let emptyText = __('Nobody found on this site.', 'minpin');
  if (!isLongEnough(typed)) emptyText = __('Type at least 2 letters.', 'minpin');
  else if (query !== typed || search.isFetching) emptyText = __('Searching…', 'minpin');
  else if (search.isError) emptyText = __('The search failed. Try again.', 'minpin');

  const onError = (err: Error) => addNotice('error', err.message);

  const confirm = () => {
    const action = pending;
    setPending(null);
    if (action === 'link' && chosen) {
      link.mutate(
        { id: employeeId, wp_user_id: chosen.id },
        {
          onSuccess: () => {
            setText('');
            setChosen(null);
            addNotice('success', __('Account linked', 'minpin'));
          },
          onError,
        },
      );
    } else if (action === 'unlink') {
      unlink.mutate(employeeId, {
        onSuccess: () => addNotice('success', __('Account unlinked', 'minpin')),
        onError,
      });
    }
  };

  const dialogText = pending === 'unlink'
    /* translators: %s: name of a WordPress user. */
    ? sprintf(__("%s will lose access to this employee's bookings. Unlink?", 'minpin'), linkedName)
    /* translators: %s: name of a WordPress user. */
    : sprintf(__("%s will see this employee's bookings and can manage them within that scope. Link?", 'minpin'), chosen ? accountName(chosen) : '');

  return (
    <FormSection level={2}
      title={__('Account', 'minpin')}
      description={__('The WordPress user who works as this employee', 'minpin')}
    >
      {linkedUserId ? (
        <div className="field field--full">
          <p>
            {/* translators: %s: name of a WordPress user. */}
            {sprintf(__('Linked to %s', 'minpin'), linkedName)}
          </p>
          {canAssign && (
            <div>
              <button
                type="button"
                className="btn btn--outline"
                disabled={busy}
                onClick={() => setPending('unlink')}
              >
                {__('Unlink account', 'minpin')}
              </button>
            </div>
          )}
        </div>
      ) : (
        <>
          <div className="field field--full">
            <p>{__('No account linked', 'minpin')}</p>
          </div>
          {canAssign && (
            // The panel sits inside the employee form; Enter must not submit it.
            <div className="field" onKeyDown={(e) => { if (e.key === 'Enter' && (e.target as HTMLElement).tagName === 'INPUT') e.preventDefault(); }}>
              <label className="field__label" htmlFor={inputId}>{__('WordPress user', 'minpin')}</label>
              <Combobox
                id={inputId}
                ariaLabel={__('WordPress user', 'minpin')}
                placeholder={byEmail ? __('Name or email', 'minpin') : __('Name or user number, like #12', 'minpin')}
                disabled={busy}
                items={found.map((account) => ({
                  id: String(account.id),
                  label: account.name,
                  disabled: account.employee !== null,
                  detail: [
                    account.email,
                    /* translators: %s: name of an employee. */
                    account.employee && sprintf(__('Already linked to %s', 'minpin'), account.employee.name),
                  ].filter(Boolean).join(' · '),
                }))}
                filter={asFound}
                emptyText={emptyText}
                selectedLabel={chosen ? accountName(chosen) : ''}
                onChange={setText}
                onSelect={(item) => setChosen(found.find(({ id }) => String(id) === item.id) ?? null)}
                renderItem={(item) => (
                  <span className="team-form__found">
                    <b>{item.label}</b>
                    {item.detail ? <small>{item.detail}</small> : null}
                  </span>
                )}
              />
              <div>
                <button
                  type="button"
                  className="btn btn--outline"
                  disabled={busy || chosen === null}
                  onClick={() => setPending('link')}
                >
                  {__('Link account', 'minpin')}
                </button>
              </div>
            </div>
          )}
        </>
      )}

      <Dialog
        open={pending !== null}
        onClose={() => setPending(null)}
        size="sm"
        icon={<IconAlertTriangle size={18} />}
        tone="warning"
        showClose={false}
        title={pending === 'unlink' ? __('Unlink account?', 'minpin') : __('Link account?', 'minpin')}
        description={dialogText}
        footer={
          <>
            <button type="button" className="btn btn--outline" onClick={() => setPending(null)}>
              {__('Cancel', 'minpin')}
            </button>
            <button type="button" className="btn btn--primary" onClick={confirm}>
              {__('Confirm', 'minpin')}
            </button>
          </>
        }
      />
    </FormSection>
  );
}
