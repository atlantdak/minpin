// One email of the list: what it is, when it goes out, and its switch.
import * as React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import type { EmailCatalog, EmailCatalogItem } from '@core/schemas/emails.schema';
import type { SettingField } from '@core/schemas/settings.schema';
import { Link } from '@web/router/Link';
import {
  IconBell,
  IconCalendarClock,
  IconCalendarPlus,
  IconCalendarX2,
  IconCheckCircle2,
  IconChevronRight,
  IconClock,
  IconCreditCard,
  IconMail,
  IconStar,
  IconUser,
} from '@web/components/ui/Icons';
import { ChangedDot } from '../../fields/FieldShell';
import type { FieldContext } from '../../GenericSection';
import { EmailStatusBadge } from './EmailStatusBadge';
import { channelName, emailStatus, hasOwnText, idleText, isEmailChanged, whenText } from './emailStatus';
import { TurnOnAccounts } from './TurnOnAccounts';
import { editLinkId, useEmailsNav } from './useEmailsNav';

const ICONS: Record<string, React.ComponentType<{ size?: number }>> = {
  customer_new_booking: IconMail,
  customer_pending_booking: IconClock,
  customer_approved_booking: IconCheckCircle2,
  customer_approved_payment: IconCreditCard,
  customer_changed_booking: IconCalendarClock,
  customer_cancelled_booking: IconCalendarX2,
  customer_reminder: IconBell,
  customer_reminder_2: IconBell,
  customer_reminder_3: IconBell,
  customer_follow_up: IconStar,
  customer_account_creation: IconUser,
  employee_new_booking: IconCalendarPlus,
  employee_changed_booking: IconCalendarClock,
  employee_cancelled_booking: IconCalendarX2,
  admin_new_booking: IconCalendarPlus,
  admin_pending_booking: IconCalendarClock,
  admin_approved_booking: IconCreditCard,
  admin_cancelled_booking: IconCalendarX2,
};

export interface EmailRowProps {
  email: EmailCatalogItem;
  catalog: EmailCatalog;
  /** The on/off setting. */
  field: SettingField;
  ctx: FieldContext;
}

export function EmailRow({ email, catalog, field, ctx }: EmailRowProps) {
  const nav = useEmailsNav();
  const on = ctx.draft[email.key] === true;
  const status = emailStatus(email, catalog, on);
  const Icon = ICONS[email.key] ?? (email.channel === 'email' ? IconMail : IconBell);
  const className = ['em-row', status === 'idle' ? 'is-idle' : '', status === 'sends' ? '' : 'is-off'].filter(Boolean).join(' ');
  const descId = `${ctx.idPrefix}-${email.key}-desc`;

  return (
    <li className={className}>
      <span className="em-ic" aria-hidden="true">
        <Icon size={18} />
      </span>
      <div className="em-row__txt">
        <div className="em-row__name">
          <b>{email.label}</b>
          {email.channel !== 'email' ? <span className="em-row__tag">· {channelName(catalog, email.channel)}</span> : null}
          {email.custom ? <span className="em-row__tag">· {__('Yours', 'minpin')}</span> : null}
          {email.custom && email.custom.services.length + email.custom.employees.length > 0 ? (
            <span className="em-row__tag">· {__('With conditions', 'minpin')}</span>
          ) : null}
          {!email.custom && hasOwnText(ctx.draft, email.key) ? <span className="em-row__tag">· {__('Your text', 'minpin')}</span> : null}
          {isEmailChanged(ctx.base, ctx.draft, email.key) ? <ChangedDot /> : null}
        </div>
        <div className="em-row__desc" id={descId}>
          {status === 'idle' ? idleText(email, catalog.confirmation_mode) : null}
          {status === 'needs_online_cancel' ? <TurnOnCancelling /> : null}
          {status === 'needs_accounts' ? <TurnOnAccounts /> : null}
          {status === 'no_channel' ? <NoChannel /> : null}
          {status === 'sends' || status === 'off' ? whenText(email, catalog.confirmation_mode, ctx.draft) : null}
        </div>
      </div>
      <span className="em-status">
        <EmailStatusBadge status={status} />
      </span>
      <label className="field__toggle-wrap em-tgl">
        <input
          type="checkbox"
          checked={on}
          disabled={field.read_only}
          /* translators: %s: the name of an email, e.g. "Booking confirmed". */
          aria-label={sprintf(__('Send “%s”', 'minpin'), email.label)}
          aria-describedby={descId}
          onChange={(e) => ctx.setValue(email.key, (e.target as HTMLInputElement).checked)}
        />
        <span className="field__toggle" aria-hidden="true" />
      </label>
      <a
        {...nav.emailLink(email.key)}
        id={editLinkId(email.key)}
        className="set-linkb em-row__link"
        /* translators: %s: the name of an email, e.g. "Booking confirmed". */
        aria-label={sprintf(__('Edit “%s”', 'minpin'), email.label)}
      >
        <span className="em-row__edit">{__('Edit', 'minpin')}</span>
        <IconChevronRight size={14} />
      </a>
    </li>
  );
}

/** The add-on that brought the channel is off. */
export function NoChannel() {
  return <>{__('The add-on that sends it is off or not installed.', 'minpin')}</>;
}

/** The sentence with its link in the middle, whatever the word order of the language. */
export function TurnOnCancelling() {
  /* translators: %s: a link with the text "Booking settings". */
  const [before, after = ''] = __('Turn on online cancelling in %s to send it.', 'minpin').split('%s');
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
