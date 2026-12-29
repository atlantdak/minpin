// Invites somebody who has no account yet: they get an email with a link to choose a password.
import * as React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { invite } from '@core/queries/useTeam';
import type { GuideRole, TeamMember } from '@core/schemas/team.schema';
import { TextField } from '@web/components/patterns/TextField';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { useRestClient } from '@web/providers/RestClientProvider';
import { FormDialog } from './FormDialog';
import { RoleCards } from './RoleCards';
import { NEEDS_EMPLOYEE } from './teamText';

export interface InviteDialogProps {
  roles: GuideRole[];
  onClose: () => void;
  /** null on a network of sites, where the person joins after accepting. */
  onInvited: (member: TeamMember | null) => void;
}

export function InviteDialog({ roles, onClose, onInvited }: InviteDialogProps) {
  const client = useRestClient();
  const { addNotice } = useAppNotices();
  const [name, setName] = React.useState('');
  const [email, setEmail] = React.useState('');
  const [role, setRole] = React.useState('');

  const save = async () => {
    const { member, mailed } = await invite(client, { name: name.trim(), email: email.trim(), role });
    if (!mailed) {
      addNotice('error', member
        ? __('The account is ready, but the email was not sent. Check the email settings, then use “Send password link”.', 'minpin')
        : __('The invitation was not sent. Check the email settings and invite again.', 'minpin'));
    } else {
      addNotice('success', member
        /* translators: %s: an email address. */
        ? sprintf(__('Invitation sent to %s.', 'minpin'), email.trim())
        /* translators: %s: an email address. */
        : sprintf(__('Invitation sent to %s. The person appears here after accepting it.', 'minpin'), email.trim()));
    }
    onClose();
    onInvited(member);
  };

  return (
    <FormDialog
      title={__('Invite a person', 'minpin')}
      saveLabel={__('Send invitation', 'minpin')}
      canSave={name.trim() !== '' && email.trim() !== '' && role !== ''}
      save={save}
      onClose={onClose}
    >
      {(saving) => (
        <>
          <TextField id="team-invite-name" label={__('Name', 'minpin')} value={name} disabled={saving} onChange={setName} />
          <TextField
            id="team-invite-email"
            label={__('Email', 'minpin')}
            type="email"
            value={email}
            disabled={saving}
            onChange={setEmail}
            help={__('We send a link to choose a password. It works for 24 hours.', 'minpin')}
          />
          <RoleCards roles={roles} value={role} disabled={saving} onChange={setRole} />
          {NEEDS_EMPLOYEE.includes(role) ? (
            <p className="field__help">{__('Next, link the person to an employee, so that they see bookings.', 'minpin')}</p>
          ) : null}
        </>
      )}
    </FormDialog>
  );
}
