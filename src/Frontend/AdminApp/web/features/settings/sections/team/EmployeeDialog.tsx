// Links an account to the employee whose bookings and schedule it opens.
import * as React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { useEmployees } from '@core/queries/useEmployees';
import { useLinkEmployeeAccount, useUnlinkEmployeeAccount } from '@core/queries/useEmployeeAccount';
import type { TeamMember } from '@core/schemas/team.schema';
import { useDebouncedValue } from '@/hooks/useDebouncedValue';
import { Combobox, type ComboboxItem } from '@web/components/ui/Combobox';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { useRestClient } from '@web/providers/RestClientProvider';
import { FormDialog } from './FormDialog';

export interface EmployeeDialogProps {
  member: TeamMember;
  onClose: () => void;
  onSaved: () => void;
}

const FIELD = 'team-employee';
/** The server has already searched. */
const asFound = (_text: string, items: ComboboxItem[]) => items;

export function EmployeeDialog({ member, onClose, onSaved }: EmployeeDialogProps) {
  const client = useRestClient();
  const { addNotice } = useAppNotices();
  const link = useLinkEmployeeAccount(client);
  const unlink = useUnlinkEmployeeAccount(client);
  const [text, setText] = React.useState('');
  const [chosen, setChosen] = React.useState(member.employee);
  const employees = useEmployees(client, { per_page: 20, search: useDebouncedValue(text.trim(), 250) });
  const items = (employees.data?.items ?? []).filter(({ status }) => status !== 'trashed');

  const save = async () => {
    try {
      if (member.employee) await unlink.mutateAsync(member.employee.id);
      if (chosen) await link.mutateAsync({ id: chosen.id, wp_user_id: member.id });
    } finally {
      // The first step may have been made even when the second one failed.
      onSaved();
    }
    addNotice('success', chosen
      /* translators: 1: a user's name, 2: an employee's name. */
      ? sprintf(__('%1$s is linked to the employee “%2$s”.', 'minpin'), member.name, chosen.name)
      /* translators: %s: a user's name. */
      : sprintf(__('%s is no longer linked to an employee.', 'minpin'), member.name));
    onClose();
  };

  return (
    <FormDialog
      /* translators: %s: a user's name. */
      title={sprintf(__('Employee of %s', 'minpin'), member.name)}
      saveLabel={__('Save link', 'minpin')}
      canSave={chosen?.id !== member.employee?.id}
      save={save}
      onClose={onClose}
    >
      {(saving) => (
        <div className="field">
          <label className="field__label" htmlFor={FIELD}>{__('Employee', 'minpin')}</label>
          <Combobox
            id={FIELD}
            ariaLabel={__('Employee', 'minpin')}
            describedBy={`${FIELD}-note`}
            placeholder={__('Not linked', 'minpin')}
            disabled={saving}
            items={[
              ...(chosen ? [{ id: '', label: __('Not linked', 'minpin') }] : []),
              ...items.map(({ id, name, wp_user_id: user }) => ({
                id: String(id),
                label: name,
                disabled: Boolean(user) && user !== member.id,
                detail: user && user !== member.id ? __('Linked to another person', 'minpin') : undefined,
              })),
            ]}
            filter={asFound}
            emptyText={employees.isFetching ? __('Searching…', 'minpin') : __('No employees found.', 'minpin')}
            selectedLabel={chosen?.name ?? ''}
            onChange={setText}
            onSelect={(item) => setChosen(item.id === '' ? null : { id: Number(item.id), name: item.label })}
            renderItem={(item) => (
              <span className="team-form__found">
                <b>{item.label}</b>
                {item.detail ? <small>{item.detail}</small> : null}
              </span>
            )}
          />
          <span id={`${FIELD}-note`} className="field__help">
            {__('Employees see their own bookings through this link, branch managers see their locations.', 'minpin')}
          </span>
        </div>
      )}
    </FormDialog>
  );
}
