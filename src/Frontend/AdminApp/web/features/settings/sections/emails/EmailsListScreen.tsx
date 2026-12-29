// The list of "Customer emails" (prototype screenEmails): the sender, the
// emails to customers, to employees and to the owner, and the email design in short.
import * as React from 'react';
import { __ } from '@wordpress/i18n';
import type { EmailCatalog } from '@core/schemas/emails.schema';
import { fieldsOf, type SettingsGroupSchema } from '@core/schemas/settings.schema';
import { Link } from '@web/router/Link';
import { ErrorState } from '@web/components/feedback/ErrorState';
import { FormSkeleton } from '@web/components/feedback/FormSkeleton';
import { FormSection } from '@web/components/patterns/FormSection';
import { Button } from '@web/components/ui/Button';
import { IconPlus } from '@web/components/ui/Icons';
import { GenericCard, GenericField, type FieldContext } from '../../GenericSection';
import { isDesignKey } from './design/designKeys';
import { EmailDesignSummary } from './EmailDesignSummary';
import { EmailRows } from './EmailRows';
import { hasDesign } from './openEmail';
import { OwnNotificationDialog } from './OwnNotificationDialog';
import { SenderCard } from './SenderCard';
import { modeName } from './emailStatus';
import { useEmailsNav } from './useEmailsNav';

export interface CatalogState {
  data: EmailCatalog | undefined;
  isError: boolean;
  error: unknown;
  refetch: () => unknown;
}

const ADMIN_EMAIL = 'admin_email';
const SENDER_FIRST = ['from_name', 'from_email'];

function NewNotification({ catalog }: { catalog: EmailCatalog }) {
  const nav = useEmailsNav();
  const [open, setOpen] = React.useState(false);
  return (
    <div className="em-new">
      <p>{__('Need another message, for example “How to prepare” two days before a visit? Make a notification of your own.', 'minpin')}</p>
      <Button size="sm" onClick={() => setOpen(true)}>
        <IconPlus size={16} />
        {__('New notification', 'minpin')}
      </Button>
      <OwnNotificationDialog
        target={open ? 'new' : null}
        catalog={catalog}
        onClose={() => setOpen(false)}
        onSaved={(saved) => {
          setOpen(false);
          nav.openEmail(`custom_${saved.id}`);
        }}
      />
    </div>
  );
}

export function EmailsListScreen({ group, ctx, catalog }: { group: SettingsGroupSchema; ctx: FieldContext; catalog: CatalogState }) {
  const fields = fieldsOf(group);
  const sender = group.sections.find((section) => section.id === 'sender');
  // Emails and the design have screens of their own; what an add-on brings is drawn as described.
  const others = group.sections.filter(
    (section) => section.id !== 'sender' && !fields[`${section.id}_text`] && !section.fields.every((field) => isDesignKey(field.key)),
  );
  const senderFields = (sender?.fields ?? []).filter((field) => field.key !== ADMIN_EMAIL);
  const place = (key: string) => (SENDER_FIRST.includes(key) ? SENDER_FIRST.indexOf(key) : SENDER_FIRST.length);

  return (
    <>
      {sender ? (
        <SenderCard group={group} ctx={ctx} fields={[...senderFields].sort((a, b) => place(a.key) - place(b.key))} />
      ) : null}
      {catalog.data ? <NewNotification catalog={catalog.data} /> : null}
      {catalog.data ? (
        <CustomerEmailsCard catalog={catalog.data} fields={fields} ctx={ctx} />
      ) : catalog.isError ? (
        <ErrorState
          title={__('The list of emails could not be loaded.', 'minpin')}
          message={catalog.error instanceof Error ? catalog.error.message : undefined}
          onRetry={() => void catalog.refetch()}
        />
      ) : (
        <FormSkeleton />
      )}
      {catalog.data ? (
        <FormSection
          title={__('Emails to employees', 'minpin')}
          description={__('Each employee gets them at the address in their card, and only about their own visits.', 'minpin')}
          className="em-flush"
        >
          <EmailRows audience="employee" catalog={catalog.data} fields={fields} ctx={ctx} />
        </FormSection>
      ) : null}
      {sender ? (
        <FormSection
          title={__('Emails to you', 'minpin')}
          description={__('Booking notices for you and your team.', 'minpin')}
          className="em-flush"
        >
          {fields[ADMIN_EMAIL] ? <GenericField field={fields[ADMIN_EMAIL]} ctx={ctx} /> : null}
          {catalog.data ? <EmailRows audience="admin" catalog={catalog.data} fields={fields} ctx={ctx} /> : null}
        </FormSection>
      ) : null}
      {catalog.data?.emails.some((email) => email.audience === 'address') ? (
        <FormSection
          title={__('To other addresses', 'minpin')}
          description={__('Notifications you made for somebody else, for example a partner.', 'minpin')}
          className="em-flush"
        >
          <EmailRows audience="address" catalog={catalog.data} fields={fields} ctx={ctx} />
        </FormSection>
      ) : null}
      {catalog.data && hasDesign(group) ? <EmailDesignSummary group={group} ctx={ctx} catalog={catalog.data} /> : null}
      {others.map((section) => (
        <GenericCard key={section.id} section={section} ctx={ctx} />
      ))}
    </>
  );
}

function CustomerEmailsCard({ catalog, fields, ctx }: { catalog: EmailCatalog; fields: ReturnType<typeof fieldsOf>; ctx: FieldContext }) {
  return (
    <FormSection
      title={__('Emails to customers', 'minpin')}
      description={__('Turn an email off to stop sending it. Open one to change its words.', 'minpin')}
      className="em-flush"
      headerExtra={
        <span className="em-hd-mode">
          <span>
            {__('Bookings:', 'minpin')} <b>{modeName(catalog.confirmation_mode)}</b>
          </span>
          <Link
            to={{ tab: 'booking', params: {} }}
            className="set-linkb"
            aria-label={__('Change how bookings are confirmed', 'minpin')}
          >
            {__('Change', 'minpin')}
          </Link>
        </span>
      }
    >
      <EmailRows audience="customer" catalog={catalog} fields={fields} ctx={ctx} />
    </FormSection>
  );
}
