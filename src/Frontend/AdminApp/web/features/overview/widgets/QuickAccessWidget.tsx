// src/Frontend/AdminApp/web/features/overview/widgets/QuickAccessWidget.tsx
import React from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import { WidgetCard } from './WidgetCard';
import { Link } from '@web/router/Link';
import { useCanOpenModule } from '@web/capabilities/useCanOpenModule';
import type { AppRoutePatch } from '@core/routing/AppRoute';
import type { OverviewBoard } from '@core/schemas/overview.schema';
import { IconCalendar, IconCalendarClock, IconSettings, IconTag, IconUser, IconUsers } from '@web/components/ui/Icons';

type Totals = OverviewBoard['totals'];

interface Item {
  label: string;
  /** What is there now; the plain description when the number is not the viewer's to see. */
  note: (t: Totals | undefined) => string;
  icon: typeof IconCalendar;
  to: AppRoutePatch & { module: string };
}

const count = (n: number | null | undefined, words: (n: number) => string, otherwise: string): string =>
  (n === null || n === undefined ? otherwise : words(n));

const ITEMS: Item[] = [
  {
    label: __('Bookings', 'minpin'),
    icon: IconCalendar,
    note: (t) => count(t?.upcoming, (n) => sprintf(/* translators: %d: number of bookings. */ __('%d upcoming', 'minpin'), n), __('View and manage bookings', 'minpin')),
    to: { module: 'bookings', view: 'list' },
  },
  {
    label: __('Services', 'minpin'),
    icon: IconTag,
    note: (t) => count(t?.services, (n) => sprintf(/* translators: %d: number of services. */ _n('%d service', '%d services', n, 'minpin'), n), __('Prices and length', 'minpin')),
    to: { module: 'services', view: 'list' },
  },
  {
    label: __('Employees', 'minpin'),
    icon: IconUsers,
    note: (t) => count(t?.working_today, (n) => sprintf(/* translators: %d: number of people. */ __('%d working today', 'minpin'), n), __('Your team', 'minpin')),
    to: { module: 'employees', view: 'list' },
  },
  {
    label: __('Customers', 'minpin'),
    icon: IconUser,
    note: (t) => count(t?.customers, (n) => sprintf(/* translators: %d: number of customers. */ _n('%d customer', '%d customers', n, 'minpin'), n), __('Contacts and history', 'minpin')),
    to: { module: 'customers', view: 'list' },
  },
  { label: __('Schedules', 'minpin'), icon: IconCalendarClock, note: () => __('Hours and days off', 'minpin'), to: { module: 'schedules' } },
  { label: __('Settings', 'minpin'), icon: IconSettings, note: () => __('Confirmation, emails, form', 'minpin'), to: { module: 'settings' } },
];

export function QuickAccessWidget({ totals }: { totals?: Totals }) {
  const canOpen = useCanOpenModule();
  const items = ITEMS.filter((it) => canOpen(it.to.module));
  if (items.length === 0) return null;

  return (
    <WidgetCard title={__('Quick access', 'minpin')}>
      <div className="ov-quick">
        {items.map(({ icon: Icon, ...it }) => (
          <Link key={it.label} to={it.to} className="ov-quick__item">
            <span className="ov-quick__icon" aria-hidden="true"><Icon size={18} /></span>
            <span className="ov-two">
              <b className="qa-card__label">{it.label}</b>
              <span>{it.note(totals)}</span>
            </span>
          </Link>
        ))}
      </div>
    </WidgetCard>
  );
}
