// The name and the sign-in email of somebody's account.
import * as React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { saveAccount } from '@core/queries/useTeam';
import type { TeamMember } from '@core/schemas/team.schema';
import { TextField } from '@web/components/patterns/TextField';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { useRestClient } from '@web/providers/RestClientProvider';
import { FormDialog } from './FormDialog';

export interface AccountDialogProps {
  member: TeamMember;
  onClose: () => void;
  onSaved: () => void;
}

export function AccountDialog({ member, onClose, onSaved }: AccountDialogProps) {
  const client = useRestClient();
  const { addNotice } = useAppNotices();
  const [name, setName] = React.useState(member.name);
  const [email, setEmail] = React.useState(member.email ?? '');
  const isNewName = name.trim() !== member.name;
  const isNewEmail = member.email !== null && email.trim() !== member.email;

  const save = async () => {
    const saved = await saveAccount(client, member.id, {
      ...(isNewName ? { name: name.trim() } : {}),
      ...(isNewEmail ? { email: email.trim() } : {}),
    });
    /* translators: %s: a user's name. */
    addNotice('success', sprintf(__('%s: the account is saved.', 'minpin'), saved.name));
    onClose();
    onSaved();
  };

  return (
    <FormDialog
      /* translators: %s: a user's name. */
      title={sprintf(__('Account of %s', 'minpin'), member.name)}
      saveLabel={__('Save account', 'minpin')}
      canSave={(isNewName || isNewEmail) && name.trim() !== '' && (member.email === null || email.trim() !== '')}
      save={save}
      onClose={onClose}
    >
      {(saving) => (
        <>
          <TextField id="team-account-name" label={__('Name', 'minpin')} value={name} disabled={saving} onChange={setName} />
          {member.email === null ? null : (
            <TextField
              id="team-account-email"
              label={__('Email to sign in', 'minpin')}
              type="email"
              value={email}
              disabled={saving}
              onChange={setEmail}
              help={__('Password links go to this address. The previous one gets a notice about the change.', 'minpin')}
            />
          )}
        </>
      )}
    </FormDialog>
  );
}
