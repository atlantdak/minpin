// "About this notification": what one of the owner's own is about, with the way to change or delete it.
import * as React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { useEmployees } from '@core/queries/useEmployees';
import { deleteOwnNotification, useRefreshNotifications } from '@core/queries/useEmailTools';
import { useServices } from '@core/queries/useServices';
import type { EmailCatalog, EmailCatalogItem, OwnNotification } from '@core/schemas/emails.schema';
import { ConfirmDialog } from '@web/components/feedback/ConfirmDialog';
import { FormSection } from '@web/components/patterns/FormSection';
import { Button } from '@web/components/ui/Button';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { useRestClient } from '@web/providers/RestClientProvider';
import type { FieldContext } from '../../GenericSection';
import { audienceName, channelName } from './emailStatus';
import { OwnNotificationDialog } from './OwnNotificationDialog';
import { useEmailsNav } from './useEmailsNav';

export interface OwnNotificationCardProps {
  own: OwnNotification;
  email: EmailCatalogItem;
  catalog: EmailCatalog;
  ctx: FieldContext;
}

/** A deleted service leaves its number: the notification is still only for that one. */
const namesOf = (ids: number[], items: { id: number; name: string }[] | undefined) =>
  ids.map((id) => items?.find((item) => item.id === id)?.name ?? `#${id}`).join(', ');

export function OwnNotificationCard({ own, email, catalog, ctx }: OwnNotificationCardProps) {
  const client = useRestClient();
  const nav = useEmailsNav();
  const { addNotice } = useAppNotices();
  const refresh = useRefreshNotifications();
  const services = useServices(client).data?.items;
  const employees = useEmployees(client).data?.items;
  const [editing, setEditing] = React.useState(false);
  const [deleting, setDeleting] = React.useState(false);

  const remove = async () => {
    setDeleting(false);
    try {
      await deleteOwnNotification(client, own.id);
      nav.openList();
      addNotice({ status: 'success', content: __('The notification is deleted.', 'minpin') });
      await refresh();
    } catch (error) {
      addNotice({ status: 'error', content: error instanceof Error ? error.message : String(error) });
    }
  };

  const rows: [string, string][] = [
    [__('When', 'minpin'), email.when.all ?? ''],
    [__('Who gets it', 'minpin'), audienceName(own.audience)],
    [__('How', 'minpin'), channelName(catalog, own.channel)],
  ];
  if (own.services.length > 0) rows.push([__('Services', 'minpin'), namesOf(own.services, services)]);
  if (own.employees.length > 0) rows.push([__('Employees', 'minpin'), namesOf(own.employees, employees)]);

  return (
    <FormSection
      title={__('About this notification', 'minpin')}
      description={__('You made it. Its name is only for your team.', 'minpin')}
    >
      <dl className="em-about em-full">
        {rows.map(([name, value]) => (
          <div key={name}>
            <dt>{name}</dt>
            <dd>{value}</dd>
          </div>
        ))}
      </dl>
      <div className="em-about__act em-full">
        <Button variant="outline" size="sm" onClick={() => setDeleting(true)}>{__('Delete', 'minpin')}</Button>
        <Button variant="outline" size="sm" onClick={() => setEditing(true)}>{__('Change', 'minpin')}</Button>
      </div>
      <OwnNotificationDialog
        target={editing ? own : null}
        catalog={catalog}
        onClose={() => setEditing(false)}
        onSaved={() => {
          setEditing(false);
          addNotice({ status: 'success', content: __('The notification is changed.', 'minpin') });
        }}
      />
      <ConfirmDialog
        isOpen={deleting}
        /* translators: %s: the name of a notification. */
        title={sprintf(__('Delete “%s”?', 'minpin'), own.name)}
        message={ctx.draft[email.key] === true ? __('It is on now. After that nobody gets it.', 'minpin') : __('Its text goes too.', 'minpin')}
        confirmLabel={__('Delete', 'minpin')}
        destructive
        onConfirm={() => void remove()}
        onCancel={() => setDeleting(false)}
      />
    </FormSection>
  );
}
