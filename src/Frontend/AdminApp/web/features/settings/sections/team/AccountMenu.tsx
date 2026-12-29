// What an administrator does with somebody's account: used in the team and on a customer's card.
import * as React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { endSessions, sendPasswordLink } from '@core/queries/useTeam';
import type { TeamMember } from '@core/schemas/team.schema';
import { ConfirmDialog } from '@web/components/feedback/ConfirmDialog';
import { Button } from '@web/components/ui/Button';
import { IconEdit2, IconLogOut, IconMail, IconMoreHorizontal } from '@web/components/ui/Icons';
import { Menu, type MenuItem } from '@web/components/ui/Menu';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { useRestClient } from '@web/providers/RestClientProvider';
import { AccountDialog } from './AccountDialog';

export interface AccountMenuProps {
  member: TeamMember;
  /** Items of the screen itself, below those of the account. */
  extra?: MenuItem[];
  isBusy?: boolean;
  onSaved: () => void;
}

type Step = 'edit' | 'password' | 'sessions' | null;

export function AccountMenu({ member, extra = [], isBusy = false, onSaved }: AccountMenuProps) {
  const client = useRestClient();
  const { addNotice } = useAppNotices();
  const [step, setStep] = React.useState<Step>(null);
  const [working, setWorking] = React.useState(false);

  const items: MenuItem[] = [
    ...(member.account_locked ? [] : [
      { id: 'edit', label: __('Edit name and email…', 'minpin'), icon: <IconEdit2 size={16} />, onSelect: () => setStep('edit') },
      { id: 'password', label: __('Send password link…', 'minpin'), icon: <IconMail size={16} />, onSelect: () => setStep('password') },
      { id: 'sessions', label: __('Sign out everywhere…', 'minpin'), icon: <IconLogOut size={16} />, onSelect: () => setStep('sessions') },
    ]),
    ...extra,
  ];
  if (items.length === 0) return null;

  const run = async (action: () => Promise<void>, done: string) => {
    setStep(null);
    setWorking(true);
    try {
      await action();
      addNotice('success', done);
    } catch (error) {
      addNotice('error', error instanceof Error ? error.message : String(error));
    } finally {
      setWorking(false);
    }
  };

  return (
    <>
      <Menu
        align="end"
        /* translators: %s: a user's name. */
        ariaLabel={sprintf(__('Actions: %s', 'minpin'), member.name)}
        trigger={
          <Button
            variant="outline"
            iconOnly
            loading={isBusy || working}
            /* translators: %s: a user's name. */
            aria-label={sprintf(__('Actions: %s', 'minpin'), member.name)}
          >
            <IconMoreHorizontal size={18} />
          </Button>
        }
        items={items}
      />
      {step === 'edit' ? <AccountDialog member={member} onClose={() => setStep(null)} onSaved={onSaved} /> : null}
      <ConfirmDialog
        isOpen={step === 'password'}
        /* translators: %s: a user's name. */
        title={sprintf(__('Send a password link to %s?', 'minpin'), member.name)}
        message={
          <p>
            {member.email
              /* translators: %s: an email address. */
              ? sprintf(__('A link to choose a new password goes to %s. Until it is used, the present password works.', 'minpin'), member.email)
              : __('A link to choose a new password goes to their email. Until it is used, the present password works.', 'minpin')}
          </p>
        }
        confirmLabel={__('Send link', 'minpin')}
        onConfirm={() => void run(
          () => sendPasswordLink(client, member.id),
          /* translators: %s: a user's name. */
          sprintf(__('%s: the password link is sent.', 'minpin'), member.name),
        )}
        onCancel={() => setStep(null)}
      />
      <ConfirmDialog
        isOpen={step === 'sessions'}
        /* translators: %s: a user's name. */
        title={sprintf(__('Sign %s out everywhere?', 'minpin'), member.name)}
        message={<p>{__('They will have to sign in again on every device. Unsaved work there is lost.', 'minpin')}</p>}
        confirmLabel={__('Sign out', 'minpin')}
        onConfirm={() => void run(
          () => endSessions(client, member.id),
          /* translators: %s: a user's name. */
          sprintf(__('%s is signed out everywhere.', 'minpin'), member.name),
        )}
        onCancel={() => setStep(null)}
      />
    </>
  );
}
