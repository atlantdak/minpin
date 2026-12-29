// src/Frontend/AdminApp/web/features/customers/CustomersList.tsx
import React from 'react';
import { __, sprintf, _n } from '@wordpress/i18n';
import { Page } from '@web/components/layout/Page';
import { LoadError } from '@web/components/feedback/LoadError';
import { EntityListView, type Column } from '@web/components/patterns/EntityListView';
import { FilterBar } from '@web/components/patterns/FilterBar';
import { Avatar } from '@web/components/ui/Avatar';
import { MoneyDisplay } from '@web/components/ui/MoneyDisplay';
import { useRestClient } from '@web/providers/RestClientProvider';
import { useBootPayload } from '@web/providers/BootProvider';
import { useCan } from '@web/capabilities/useCan';
import { formatSiteLongDate } from '@core/time/siteTime';
import { useBuildHref, useSetRoute } from '@web/router/RouterProvider';
import { pageOf, useAddressState } from '@web/router/useAddressState';
import { useCustomers } from '@core/queries/useCustomers';
import type { CustomerEntity } from '@core/schemas/customers.schema';
import { IconPlus, IconUsers } from '@web/components/ui/Icons';
import { shownPhone } from './shownPhone';

const PER_PAGE = 20;

const contactLink = (scheme: 'mailto' | 'tel', value: string | null | undefined) =>
  value ? <a className="cat-link" href={`${scheme}:${value}`} onClick={(e) => e.stopPropagation()}>{value}</a> : '—';

export function CustomersList() {
  const client = useRestClient();
  const setRoute = useSetRoute();
  const buildHref = useBuildHref();
  const { settingsSummary, env } = useBootPayload();
  const siteCurrency = settingsSummary.currency ?? 'USD';
  const canBook = useCan('minpin_manage_bookings');

  const [shown, show] = useAddressState({ search: '', paged: '1' });
  const { search } = shown;
  const page = pageOf(shown.paged);
  const setPage = (next: number) => show({ paged: String(next) });

  // Reset to the first page whenever the search term changes.
  const onSearchChange = (v: string) => show({ search: v, paged: '1' });

  const params: Record<string, string | number | boolean | undefined> = { per_page: PER_PAGE, page };
  if (search) params.search = search;

  const { data, isLoading, isPlaceholderData, isError, error, isFetching, refetch } = useCustomers(client, params, { keepRows: true });
  const rows = data?.items ?? [];
  const total = data?.totalItems ?? rows.length;
  const totalPages = data?.totalPages ?? 1;

  const columns: Column<CustomerEntity>[] = [
    // The server leaves contacts out for a branch manager.
    ...(rows.length === 0 || rows.some((c) => c.email !== undefined || c.phone !== undefined) ? [
      { key: 'email', label: __('Email', 'minpin'), card: 'wide' as const, render: (c: CustomerEntity) => contactLink('mailto', c.email) },
      { key: 'phone', label: __('Phone', 'minpin'), card: 'wide' as const, render: (c: CustomerEntity) => contactLink('tel', shownPhone(c)) },
    ] : []),
    {
      key: 'bookings',
      label: __('Bookings', 'minpin'),
      render: (c) => <span className="tabular-nums">{c.stats?.total_bookings ?? 0}</span>,
    },
    // The server leaves total_spent out for a viewer without minpin_read_payments (receptionist).
    ...(rows.length === 0 || rows.some((c) => c.stats?.total_spent !== undefined) ? [{
      key: 'spent',
      label: __('Total spent', 'minpin'),
      render: (c: CustomerEntity) => <span className="cat-strong"><MoneyDisplay amount={String(c.stats?.total_spent ?? '0')} currency={siteCurrency} /></span>,
    }] : []),
  ];

  function openDetail(customer: CustomerEntity): void {
    setRoute({ view: 'detail', entityId: customer.id, params: {} });
  }

  return (
    <Page
      title={__('Customers', 'minpin')}
      subtitle={isLoading || isError ? undefined : sprintf(_n('%d customer', '%d customers', total, 'minpin'), total)}
      breadcrumbs={[{ label: __('Overview', 'minpin'), to: { module: 'home' } }, { label: __('Customers', 'minpin') }]}
      primaryActions={canBook ? [{ id: 'new-booking', label: __('New booking', 'minpin'), icon: <IconPlus size={14} />, onClick: () => setRoute({ module: 'bookings', view: 'new', entityId: null, params: {} }) }] : []}
      toolbar={(
        <FilterBar
          searchValue={search}
          searchPlaceholder={__('Search customers…', 'minpin')}
          onSearchChange={onSearchChange}
        />
      )}
    >
      {isError ? (
        <LoadError error={error} onRetry={() => void refetch()} isRetrying={isFetching} />
      ) : (
        <EntityListView<CustomerEntity>
          columns={columns}
          leadLabel={__('Name', 'minpin')}
          lead={(c) => ({
            media: <Avatar name={c.name || c.email || 'Guest'} size="md" />,
            title: c.name || '—',
            sub: c.is_erased ? `#${c.id}` : c.date_created_gmt
              ? sprintf(__('Customer since %s', 'minpin'), formatSiteLongDate(c.date_created_gmt, env.timezone, env.localeBcp47 ?? 'en-US'))
              : undefined,
            href: buildHref({ module: 'customers', view: 'detail', entityId: c.id, params: {} }),
          })}
          rows={rows}
          total={total}
          isLoading={isLoading}
          isRefreshing={isPlaceholderData}
          search={search ? { onClear: () => onSearchChange('') } : undefined}
          emptyIcon={IconUsers}
          emptyTitle={__('No customers yet', 'minpin')}
          emptyDescription={__('Customers appear here once they book, or when you add them from a booking.', 'minpin')}
          onRowClick={openDetail}
          pagination={{ page, pageSize: PER_PAGE, onChange: setPage, totalPages }}
        />
      )}
    </Page>
  );
}
