// One email of "Customer emails" (prototype screenEdit): when it goes out,
// its words, and who else gets it.
import * as React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import type { EmailCatalog, EmailCatalogItem } from '@core/schemas/emails.schema';
import { fieldsOf, type SettingsGroupSchema } from '@core/schemas/settings.schema';
import { useEmailPreview } from '@core/queries/useEmailTools';
import { useRestClient } from '@web/providers/RestClientProvider';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { FormSection } from '@web/components/patterns/FormSection';
import { Button } from '@web/components/ui/Button';
import { IconAlertTriangle, IconEye, IconEyeOff, IconMoreHorizontal, IconRotateCcw } from '@web/components/ui/Icons';
import { Menu } from '@web/components/ui/Menu';
import type { FieldContext } from '../../GenericSection';
import { IconPalette } from './design/designIcons';
import { EmailMessageCard } from './EmailMessageCard';
import { EmailPreviewCard } from './EmailPreviewCard';
import { EmailStatusBadge } from './EmailStatusBadge';
import { NoChannel, TurnOnCancelling } from './EmailRow';
import { OwnNotificationCard } from './OwnNotificationCard';
import { senderOf } from './InboxLine';
import { RecipientsField } from './RecipientsField';
import { SendTestButton } from './SendTestButton';
import { TurnOnAccounts } from './TurnOnAccounts';
import { VisitTimeCard } from './VisitTimeCard';
import { TEXT_PARTS, emailStatus, hasOwnText, idleText, leadKey, modeName, sendAtKey, whenText } from './emailStatus';
import { draftToSend } from './lib/draftToSend';
import { useEmailsNav } from './useEmailsNav';

export interface EmailEditScreenProps {
  group: SettingsGroupSchema;
  ctx: FieldContext;
  email: EmailCatalogItem;
  catalog: EmailCatalog;
}

export function EmailEditScreen({ group, ctx, email, catalog }: EmailEditScreenProps) {
  const { addNotice } = useAppNotices();
  const nav = useEmailsNav();
  const toSend = draftToSend(group, ctx.base, ctx.draft);
  // Annotated: the marks tell whether the design gives this email its button.
  const preview = useEmailPreview(useRestClient(), email.key, toSend.values, { annotate: true });
  const buttonShown = preview.preview?.html.includes('data-minpin-block="button"') ?? false;
  const fields = fieldsOf(group);
  const mode = catalog.confirmation_mode;
  const on = ctx.draft[email.key] === true;
  const isEmail = email.channel === 'email';
  const status = emailStatus(email, catalog, on);
  const own = hasOwnText(ctx.draft, email.key);
  const times = [fields[leadKey(email.key)], fields[sendAtKey(email.key)]].filter(Boolean);
  const recipients = fields[`${email.key}_recipients`];

  const restore = () => {
    const keys = TEXT_PARTS.map((part) => `${email.key}_${part}`);
    const before = keys.map((key) => ctx.draft[key]);
    keys.forEach((key) => ctx.setValue(key, ''));
    addNotice({
      status: 'success',
      content: __('Standard text restored.', 'minpin'),
      actions: [{ label: __('Undo', 'minpin'), onClick: () => keys.forEach((key, i) => ctx.setValue(key, before[i])) }],
    });
  };

  return (
    <>
      <div className="em-ed-hd">
        <div className="em-ed-hd__txt">
          <EmailStatusBadge status={status} />
          <span>
            {status === 'idle' ? idleText(email, mode) : null}
            {status === 'needs_online_cancel' ? <TurnOnCancelling /> : null}
            {status === 'needs_accounts' ? <TurnOnAccounts /> : null}
            {status === 'no_channel' ? <NoChannel /> : null}
            {status === 'sends' || status === 'off' ? whenText(email, mode, ctx.draft) : null}
            {email.audience === 'employee' && isEmail ? ` ${__('Goes to the address in the employee’s card.', 'minpin')}` : null}
            {email.audience === 'admin' && isEmail ? ` ${__('Goes to your email for booking notifications.', 'minpin')}` : null}
          </span>
        </div>
        <div className="em-ed-hd__act">
          {isEmail ? (
            <SendTestButton
              email={email}
              toSend={toSend}
              ctx={ctx}
              fields={fields}
              onInvalid={(key) => document.getElementById(`${ctx.idPrefix}-${key}`)?.focus()}
            />
          ) : null}
          <Menu
            align="end"
            ariaLabel={__('More actions', 'minpin')}
            trigger={
              <Button variant="outline" size="sm" iconOnly aria-label={__('More actions', 'minpin')}>
                <IconMoreHorizontal size={18} />
              </Button>
            }
            items={[
              ...(isEmail
                ? [{
                    id: 'design',
                    label: __('Open email design', 'minpin'),
                    icon: <IconPalette />,
                    onSelect: () => nav.openDesign(undefined, email.key),
                  }]
                : []),
              {
                id: 'restore',
                label: __('Restore standard text', 'minpin'),
                icon: <IconRotateCcw size={16} />,
                disabled: !own,
                onSelect: restore,
              },
              {
                id: 'toggle',
                label: on ? __('Turn off', 'minpin') : __('Turn on', 'minpin'),
                icon: on ? <IconEyeOff size={16} /> : <IconEye size={16} />,
                dividerBefore: true,
                onSelect: () => ctx.setValue(email.key, !on),
              },
            ]}
          />
        </div>
      </div>
      {status === 'idle' ? (
        <p className="set-note set-note--warn em-idle-note">
          <IconAlertTriangle size={16} />
          <span>
            {sprintf(
              /* translators: %s: the name of a confirmation mode, e.g. "Confirm immediately". */
              __('Your bookings are on “%s”, so this email doesn’t go out right now. You can still get it ready.', 'minpin'),
              modeName(mode),
            )}
          </span>
        </p>
      ) : null}
      <div className="eed">
        <div className="eed__main">
          {email.custom ? <OwnNotificationCard own={email.custom} email={email} catalog={catalog} ctx={ctx} /> : null}
          {times.length > 0 ? <VisitTimeCard isAfter={email.timed === 'after'} fields={times} ctx={ctx} /> : null}
          <EmailMessageCard
            email={email}
            catalog={catalog}
            fields={fields}
            ctx={ctx}
            own={own}
            buttonShown={buttonShown}
            onRestore={restore}
          />
          {recipients ? (
            <FormSection
              title={__('Recipients', 'minpin')}
              description={
                email.audience === 'address'
                  ? __('It goes to these addresses and to nobody else.', 'minpin')
                  : email.audience === 'customer'
                  ? __('They get a copy without the cancel link. The customer does not see them.', 'minpin')
                  : __('Teammates who should get this email too.', 'minpin')
              }
            >
              <RecipientsField
                field={recipients}
                ctx={ctx}
                emptyText={email.audience === 'address' ? __('Add an address: without one nothing is sent.', 'minpin') : undefined}
              />
            </FormSection>
          ) : null}
        </div>
        <div className="eed__side">
          <EmailPreviewCard email={email} sender={senderOf(fields, ctx.draft)} state={preview} />
        </div>
      </div>
    </>
  );
}
