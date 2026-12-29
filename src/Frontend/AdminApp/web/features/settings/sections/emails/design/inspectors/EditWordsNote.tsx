// The look is set here, the words — in each email.
import * as React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import type { EmailCatalogItem } from '@core/schemas/emails.schema';
import { IconInfo } from '@web/components/ui/Icons';
import { useEmailsNav } from '../../useEmailsNav';
import { DesignNote } from '../fields';

export function EditWordsNote({ email }: { email: EmailCatalogItem }) {
  const nav = useEmailsNav();
  return (
    <DesignNote icon={<IconInfo size={16} />}>
      {__('Each email has its own words.', 'minpin')}{' '}
      <a {...nav.emailLink(email.key)} className="em-inline-link">
        {/* translators: %s: the name of an email, e.g. "Booking confirmed". */}
        {sprintf(__('Edit “%s”', 'minpin'), email.label)}
      </a>
    </DesignNote>
  );
}
