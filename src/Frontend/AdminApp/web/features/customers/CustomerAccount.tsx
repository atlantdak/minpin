// The account a customer signs in with. Who manages the team also manages it
// here; anybody else only sees that there is one.
import React from 'react';
import { __ } from '@wordpress/i18n';
import { useRefreshTeam, useTeamUser } from '@core/queries/useTeam';
import { useCan } from '@web/capabilities/useCan';
import { AccountMenu } from '@web/features/settings/sections/team/AccountMenu';
import { useRestClient } from '@web/providers/RestClientProvider';

export function CustomerAccount({ userId }: { userId: number }) {
  const canManage = useCan('manage_options');
  const { data: account } = useTeamUser(useRestClient(), canManage ? userId : null);
  const refresh = useRefreshTeam();

  return (
    <div className="cust-account">
      <div className="cust-account__who">
        <span>{__('Has an account on the site', 'minpin')}</span>
        {account ? <small>{[account.name, account.email].filter(Boolean).join(' · ')}</small> : null}
      </div>
      {account ? <AccountMenu member={account} onSaved={refresh} /> : null}
    </div>
  );
}
