// src/Frontend/AdminApp/web/features/services/ServicesList.tsx
import React, { useState } from 'react';
import { __, sprintf, _n, _x } from '@wordpress/i18n';
import { Page } from '@web/components/layout/Page';
import { EntityListView, type Column } from '@web/components/patterns/EntityListView';
import { FilterBar } from '@web/components/patterns/FilterBar';
import { EntityStatusBadge } from '@web/components/feedback/EntityStatusBadge';
import { ServiceCategoriesDialog } from './ServiceCategoriesDialog';
import {
  useCreateService, useDeleteService, useServiceCategories, useServices, useUpdateService,
} from './service-queries';
import { copyOfService } from './copyOfService';
import { ConfirmDialog } from '@web/components/feedback/ConfirmDialog';
import { namesFor, usePeople } from '@web/features/catalog/catalog-queries';
import { durationLabel, listNames, statusCounts } from '@core/catalog/facts';
import { useBuildHref, useSetRoute } from '@web/router/RouterProvider';
import { useAddressState } from '@web/router/useAddressState';
import { StatusTabs, STATUS_PARAM, statusFilterOf, type StatusFilter } from '@web/features/catalog/StatusTabs';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { DeleteToTrashDialog } from '@web/features/catalog/DeleteToTrashDialog';
import { useBootPayload } from '@web/providers/BootProvider';
import { MoneyDisplay } from '@web/components/ui/MoneyDisplay';
import type { ServiceEntity } from '@core/schemas/services.schema';
import { IconTag, IconPlus } from '@web/components/ui/Icons';

export function ServicesList() {
  const setRoute = useSetRoute();
  const buildHref = useBuildHref();
  const { addNotice } = useAppNotices();
  const updateService = useUpdateService();
  const createService = useCreateService();
  const deleteService = useDeleteService();
  const [deleteTarget, setDeleteTarget] = useState<ServiceEntity | null>(null);

  const restore = (row: ServiceEntity) =>
    updateService.mutate(
      { id: row.id, data: { status: 'draft' } },
      {
        onSuccess: () => addNotice('success', sprintf(__('"%s" restored as inactive. Open it and turn it on when you are ready.', 'minpin'), row.name)),
        onError: (err) => addNotice('error', err.message),
      },
    );

  const [shown, show] = useAddressState({ search: '', status: 'all', category: '' });
  const { search } = shown;
  const status = statusFilterOf(shown.status);
  const setSearch = (next: string) => show({ search: next });
  const setStatus = (next: StatusFilter) => show({ status: next });
  // '' — all, '0' — without a category (the API reads 0 the same way), otherwise its id.
  const categoryFilter = shown.category;
  const setCategoryFilter = (next: string) => show({ category: next });
  const [managingCategories, setManagingCategories] = useState(false);
  const categories = useServiceCategories().data ?? [];
  // A deleted category must not go on filtering the list.
  const category = categoryFilter === '0' || categories.some((c) => String(c.id) === categoryFilter) ? categoryFilter : '';

  // A copy takes over the booking rules too, and those come in the edit context only.
  const params: Record<string, string | number | boolean | undefined> = { context: 'edit' };
  if (search) params.search = search;
  if (status !== 'all') params.status = STATUS_PARAM[status];
  if (category) params.category_id = category;

  const { data, isLoading, isPlaceholderData, isError, error, isFetching, refetch } = useServices(params, { keepRows: true });
  const counts = statusCounts(useServices({ context: 'edit' }).data);
  const rows = data?.items ?? [];
  const total = data?.totalItems ?? rows.length;

  // Services responses carry no per-row currency; format with the site currency.
  const siteCurrency = (useBootPayload().settingsSummary.currency as string | undefined) ?? 'USD';

  const { nameOf } = usePeople();

  const duplicate = (row: ServiceEntity) =>
    createService.mutate(copyOfService(row), {
      onSuccess: () => addNotice('success', sprintf(__('"%s" copied. The copy is inactive.', 'minpin'), row.name)),
      onError: (err) => addNotice('error', err.message),
    });

  const handleDelete = () => {
    if (!deleteTarget) return;
    deleteService.mutate(deleteTarget.id, {
      onSuccess: () => {
        addNotice('success', sprintf(__('"%s" moved to Trashed', 'minpin'), deleteTarget.name));
        setDeleteTarget(null);
      },
      onError: (err) => addNotice('error', err.message),
    });
  };

  const filtered = status !== 'all' || category !== '';
  const columns: Column<ServiceEntity>[] = [
    ...(categories.length > 0
      ? [{
          key: 'category',
          label: __('Category', 'minpin'),
          render: (s: ServiceEntity) => categories.find((c) => c.id === s.category_id)?.name ?? '—',
        }]
      : []),
    { key: 'duration', label: __('Duration', 'minpin'), render: (s) => durationLabel(s.duration) },
    {
      key: 'price',
      label: __('Price', 'minpin'),
      render: (s) => <span className="cat-strong"><MoneyDisplay amount={String(s.price)} currency={siteCurrency} /></span>,
    },
    { key: 'people', label: __('Who does it', 'minpin'), render: (s) => listNames(namesFor(s.employees, nameOf)) },
    { key: 'status', label: __('Status', 'minpin'), card: 'badge', render: (s) => <EntityStatusBadge status={s.status_enum} /> },
  ];

  return (
    <Page
      title={__('Services', 'minpin')}
      subtitle={!data ? undefined : sprintf(_n('%d service', '%d services', total, 'minpin'), total)}
      breadcrumbs={[{ label: __('Overview', 'minpin'), to: { module: 'home' } }, { label: __('Services', 'minpin') }]}
      primaryActions={[{ id: 'new', label: __('Add service', 'minpin'), icon: <IconPlus size={14} />, onClick: () => setRoute({ module: 'services', view: 'new', params: {} }) }]}
      secondaryActions={[{ id: 'categories', label: __('Categories', 'minpin'), onClick: () => setManagingCategories(true) }]}
      toolbar={(
        <FilterBar
          searchValue={search}
          searchPlaceholder={__('Search services…', 'minpin')}
          onSearchChange={setSearch}
        />
      )}
    >
      <EntityListView<ServiceEntity>
        columns={columns}
        leadLabel={_x('Name', 'of a service, location or view', 'minpin')}
        lead={(s) => ({
          media: <span className="cat-tile" aria-hidden="true"><IconTag size={18} /></span>,
          title: s.name,
          sub: s.description,
          href: buildHref({ module: 'services', view: 'edit', entityId: s.id }),
        })}
        toolbar={(
          <>
            <StatusTabs value={status} onChange={setStatus} counts={counts} />
            {(categories.length > 0 || category !== '') && (
              <select
                className="field__select filter-bar__select"
                aria-label={__('Category', 'minpin')}
                value={category}
                onChange={(e) => setCategoryFilter((e.target as HTMLSelectElement).value)}
              >
                <option value="">{__('All categories', 'minpin')}</option>
                {categories.map((c) => <option key={c.id} value={String(c.id)}>{c.name}</option>)}
                <option value="0">{__('Without category', 'minpin')}</option>
              </select>
            )}
          </>
        )}
        search={search ? { onClear: () => setSearch('') } : undefined}
        rows={rows}
        total={total}
        isLoading={isLoading}
        failed={isError && !data && { error, onRetry: () => void refetch(), isRetrying: isFetching }}
        isRefreshing={isPlaceholderData}
        onRowClick={(row) => setRoute({ module: 'services', view: 'edit', entityId: row.id })}
        emptyIcon={IconTag}
        emptyTitle={filtered ? __('No services match', 'minpin') : __('No services yet', 'minpin')}
        emptyDescription={filtered
          ? __('Choose another status or category.', 'minpin')
          : __('Create your first service to start accepting bookings.', 'minpin')}
        emptyAction={filtered ? undefined : { label: __('+ Add service', 'minpin'), onClick: () => setRoute({ module: 'services', view: 'new', params: {} }) }}
        rowActions={(row) =>
          row.status_enum === 'trashed'
            ? [{ id: 'restore', label: __('Restore', 'minpin'), onSelect: () => restore(row) }]
            : [
                { id: 'edit', label: __('Edit', 'minpin'), onSelect: () => setRoute({ module: 'services', view: 'edit', entityId: row.id }) },
                { id: 'duplicate', label: __('Duplicate', 'minpin'), onSelect: () => duplicate(row) },
                { id: 'delete', label: __('Delete', 'minpin'), destructive: true, dividerBefore: true, onSelect: () => setDeleteTarget(row) },
              ]
        }
        rowActionsLabel={(row) => row.name}
      />
      {deleteTarget && (
        <DeleteToTrashDialog
          of={{ service_id: deleteTarget.id }}
          title={__('Delete service', 'minpin')}
          message={sprintf(__('"%s" moves to Trashed. Customers can no longer book it, and you can restore it later.', 'minpin'), deleteTarget.name)}
          isDeleting={deleteService.isPending}
          onConfirm={handleDelete}
          onCancel={() => setDeleteTarget(null)}
        />
      )}
      {managingCategories && <ServiceCategoriesDialog onClose={() => setManagingCategories(false)} />}
    </Page>
  );
}
