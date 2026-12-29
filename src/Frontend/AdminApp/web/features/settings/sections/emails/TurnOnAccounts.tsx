// Why the "Account created" email does not go out, with a way to the setting.
import * as React from 'react';
import { __ } from '@wordpress/i18n';
import { Link } from '@web/router/Link';

export function TurnOnAccounts() {
  /* translators: %s: a link with the text "Booking settings". */
  const [before, after = ''] = __('Turn on customer accounts in %s to send it.', 'minpin').split('%s');
  return (
    <>
      {before}
      <Link to={{ tab: 'booking', params: {} }} className="em-inline-link">
        {__('Booking settings', 'minpin')}
      </Link>
      {after}
    </>
  );
}
