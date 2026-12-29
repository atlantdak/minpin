// CustomerSnapshotCard.tsx — body of the "Customer" card on the booking detail (Stage 2, Task 10).
//
// Avatar + name, a muted "N bookings · spent $X" line (only for a viewer who may read the customer
// record), Call and Email, the booking's contact lines and a link to the customer's own detail page. The card chrome (title, border) belongs to BookingDetailView.

import React from 'react';
import type { CustomerSnapshot, EmbeddedCustomer } from '@core/schemas/booking.schema';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Link } from '@web/router/Link';
import { IconMail, IconPhone } from '@web/components/ui/Icons';
import { Avatar } from '@web/components/ui/Avatar';
import { MoneyDisplay } from '@web/components/ui/MoneyDisplay';
import { useOptionalBootPayload } from '@web/providers/BootProvider';
import { mayOpen } from '@web/capabilities/useCanOpenModule';
import { useRestClient } from '@web/providers/RestClientProvider';
import { useCustomer } from '@core/queries/useCustomers';

interface Props {
  customer: CustomerSnapshot;
  /**
   * The customer profile from `_embedded.customer[0]` (spec F45). Its name stands in when the
   * booking's snapshot name is empty; contacts still come from the snapshot.
   */
  profile?: EmbeddedCustomer;
  /** When the customer accepted the site's terms, ready to show; null when they were not asked. */
  termsAccepted?: string | null;
  /** Currency of the "spent" total when the site currency is unknown. */
  currency?: string;
}

/**
 * "6 bookings · spent $240.00". Its own component so the customer query only runs for a viewer the
 * REST route lets read the customer (minpin_manage_customers OR minpin_read_customers_pii).
 */
function CustomerStatsLine({ customerId, currency }: { customerId: number; currency: string }) {
  const client = useRestClient();
  const { data } = useCustomer(client, customerId);
  if (!data?.stats) return null;
  const count = data.stats.total_bookings;
  return (
    <p className="cust-snap__stats" data-testid="customer-stats">
      {sprintf(_n('%d booking', '%d bookings', count, 'minpin'), count)}
      {data.stats.total_spent !== undefined && (
        <>
          {' · '}
          {__('spent', 'minpin')}{' '}
          <MoneyDisplay amount={data.stats.total_spent} currency={currency} />
        </>
      )}
    </p>
  );
}

export function CustomerSnapshotCard({ customer, profile, termsAccepted, currency }: Props) {
  const boot = useOptionalBootPayload();
  const caps = boot?.viewer?.capabilities ?? {};
  const canReadCustomer = Boolean(caps.minpin_manage_customers || caps.minpin_read_customers_pii);
  // The profile link shows only when the Customers screen would open for this viewer.
  const customersRoute = boot?.routing?.routeRegistry?.customers;
  const canOpenProfile = customersRoute !== undefined && mayOpen(customersRoute.capability, caps);
  const statsCurrency = boot?.settingsSummary?.currency ?? currency ?? 'USD';

  const { id, name, email, phone } = customer;
  // Снимок клиента приходит пустыми СТРОКАМИ, а не null: проверка != null их
  // пропускала, и карточка рисовала пустой заголовок и пустые абзацы — на
  // экране оставалась одна ссылка «Открыть профиль». Найдено на живых данных.
  const nameText = name?.trim() || profile?.name?.trim() || '';
  const emailText = email?.trim() || '';
  const phoneText = phone?.trim() || '';
  // Последняя ступень — номер записи: он хотя бы опознаёт клиента,
  // тогда как безликое «Customer» не говорит ничего (из #39).
  const title =
    nameText
    || emailText
    || (id != null ? `${__('Customer', 'minpin')} #${id}` : __('Customer', 'minpin'));
  const showEmail = emailText !== '' && emailText !== title;

  return (
    <div className="minpin-customer-snapshot">
      <div className="cust-snap__who">
        {/* Only a real name produces initials — "Customer #1" would render as the monogram "C#". */}
        {nameText !== '' && <Avatar name={nameText} size="md" className="cust-snap__avatar" />}
        <div className="cust-snap__id">
          <h3 className="cust-snap__name">{title}</h3>
          {canReadCustomer && id != null && <CustomerStatsLine customerId={id} currency={statsCurrency} />}
        </div>
      </div>
      {(emailText !== '' || phoneText !== '') && (
        <div className="cust-snap__reach">
          {phoneText !== '' && (
            <a className="btn btn--outline" href={`tel:${phoneText.replace(/[^+\d]/g, '')}`}>
              <IconPhone size={16} />
              {__('Call', 'minpin')}
            </a>
          )}
          {emailText !== '' && (
            <a className="btn btn--outline" href={`mailto:${encodeURIComponent(emailText).replace(/%40/g, '@')}`}>
              <IconMail size={16} />
              {__('Email', 'minpin')}
            </a>
          )}
        </div>
      )}
      {(showEmail || phoneText !== '') && (
        <div className="cust-snap__contacts">
          {showEmail && <p className="minpin-snapshot-email">{emailText}</p>}
          {phoneText !== '' && <p className="minpin-snapshot-phone">{phoneText}</p>}
        </div>
      )}
      {termsAccepted && (
        <p className="cust-snap__stats" data-testid="terms-accepted">
          {sprintf(
            /* translators: %s: date and time. */
            __('Accepted the terms on %s', 'minpin'),
            termsAccepted,
          )}
        </p>
      )}
      {canOpenProfile && id != null && (
        <Link
          to={{ module: 'customers', view: 'detail', entityId: id }}
          className="minpin-profile-link"
          data-testid="open-customer-profile"
        >
          {__('Open customer profile →', 'minpin')}
        </Link>
      )}
    </div>
  );
}
