// src/Frontend/AdminApp/web/features/overview/widgets/ActivitiesWidget.tsx
import React from 'react';
import { __ } from '@wordpress/i18n';
import { WidgetCard } from './WidgetCard';
import { MoreLink } from './MoreLink';
import type { ActivityEntry } from '../mockData';
import { useCanOpenModule } from '@web/capabilities/useCanOpenModule';
import {
  IconActivity, IconCalendar, IconCalendarClock, IconCreditCard, IconMail, IconMapPin, IconSettings, IconTag, IconTicket, IconUser, IconUsers, IconX,
} from '@web/components/ui/Icons';

const ICONS: Record<string, typeof IconActivity> = {
  booking: IconCalendar,
  reservation: IconCalendar,
  payment: IconCreditCard,
  refund: IconCreditCard,
  customer: IconUser,
  employee: IconUsers,
  schedule: IconCalendarClock,
  service: IconTag,
  location: IconMapPin,
  coupon: IconTicket,
  settings: IconSettings,
  notification: IconMail,
  reminder: IconMail,
  email: IconMail,
};

function iconFor(kind = ''): typeof IconActivity {
  if (/cancel|delet|eras/.test(kind)) return IconX;
  return ICONS[kind.split(/[._]/)[0]] ?? IconActivity;
}

export function ActivitiesWidget({ items }: { items: ActivityEntry[] }) {
  const canOpen = useCanOpenModule();
  return (
    <WidgetCard
      title={__('Activity', 'minpin')}
      action={canOpen('activity') ? (
        <MoreLink to={{ module: 'activity', view: 'list' }} label={__('View all', 'minpin')} about={__('activity', 'minpin')} />
      ) : undefined}
    >
      {items.length === 0 ? (
        <p className="ov-empty">{__('No activity yet.', 'minpin')}</p>
      ) : (
        <ul className="ov-activity">
          {items.map((item) => {
            const Icon = iconFor(item.kind);
            return (
              <li key={item.id}>
                <span className="ov-activity__icon" aria-hidden="true"><Icon size={16} /></span>
                <span className="ov-two">
                  <b>{item.action}</b>
                  <span>{item.actor.name}, {item.at}</span>
                </span>
              </li>
            );
          })}
        </ul>
      )}
    </WidgetCard>
  );
}
