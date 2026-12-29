// src/Frontend/AdminApp/web/features/locations/LocationsList.tsx
import React, { useState } from 'react';
import { __, _n, sprintf, _x } from '@wordpress/i18n';
import { Page } from '@web/components/layout/Page';
import { EntityListView, type Column } from '@web/components/patterns/EntityListView';
import { FilterBar } from '@web/components/patterns/FilterBar';
import { EntityStatusBadge } from '@web/components/feedback/EntityStatusBadge';
import { useLocations, useDeleteLocation, useUpdateLocation } from './location-queries';
import { useBuildHref, useSetRoute } from '@web/router/RouterProvider';
import { useAddressState } from '@web/router/useAddressState';
import { StatusTabs, STATUS_PARAM, statusFilterOf, type StatusFilter } from '@web/features/catalog/StatusTabs';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { DeleteToTrashDialog } from '@web/features/catalog/DeleteToTrashDialog';
import { ConfirmDialog } from '@web/components/feedback/ConfirmDialog';
import type { LocationEntity } from '@core/schemas/locations.schema';
import { IconMapPin, IconPlus } from '@web/components/ui/Icons';
import { namesFor, useEmployeeLocations, usePeople } from '@web/features/catalog/catalog-queries';
import { listNames, statusCounts, whoWorksAt } from '@core/catalog/facts';

export function LocationsList() {
  const setRoute = useSetRoute();
  const buildHref = useBuildHref();
  const { addNotice } = useAppNotices();
  const [shown, show] = useAddressState({ search: '', status: 'all' });
  const { search } = shown;
  const status = statusFilterOf(shown.status);
  const setSearch = (next: string) => show({ search: next });
  const setStatus = (next: StatusFilter) => show({ status: next });
  const [deleteTarget, setDeleteTarget] = useState<LocationEntity | null>(null);

  const params: Record<string, string | number | boolean | undefined> = {};
  if (search) params.search = search;
  if (status !== 'all') params.status = STATUS_PARAM[status];

  const { data, isLoading, isPlaceholderData, isError, error, isFetching, refetch } = useLocations(params, { keepRows: true });
  const deleteLocation = useDeleteLocation();
  const updateLocation = useUpdateLocation();

  const restore = (row: LocationEntity) =>
    updateLocation.mutate(
      { id: row.id, data: { status: 'draft' } },
      {
        onSuccess: () => addNotice('success', sprintf(__('"%s" restored as inactive. Open it and turn it on when you are ready.', 'minpin'), row.name)),
        onError: (err) => addNotice('error', err.message),
      },
    );

  const counts = statusCounts(useLocations({}).data);
  const workplaces = useEmployeeLocations().data;
  const { nameOf } = usePeople();

  const rows = data?.items ?? [];
  const total = data?.totalItems ?? rows.length;

  const handleDelete = () => {
    if (!deleteTarget) return;
    deleteLocation.mutate(deleteTarget.id, {
      onSuccess: () => {
        addNotice('success', sprintf(__('"%s" deleted', 'minpin'), deleteTarget.name));
        setDeleteTarget(null);
      },
      onError: (err) => addNotice('error', err.message),
    });
  };

  const columns: Column<LocationEntity>[] = [
    { key: 'address', label: __('Address', 'minpin'), render: (loc) => [loc.address, loc.city].filter(Boolean).join(', ') || '\u2014' },
    {
      key: 'people',
      label: __('Works here', 'minpin'),
      render: (loc) => listNames(namesFor(whoWorksAt(workplaces, loc.id), nameOf)),
    },
    { key: 'status', label: __('Status', 'minpin'), card: 'badge', render: (loc) => <EntityStatusBadge status={loc.status_enum} /> },
  ];

  return (
    <Page
      title={__('Locations', 'minpin')}
      subtitle={!data ? undefined : sprintf(_n('%d location', '%d locations', total, 'minpin'), total)}
      breadcrumbs={[{ label: __('Overview', 'minpin'), to: { module: 'home' } }, { label: __('Locations', 'minpin') }]}
      primaryActions={[{ id: 'new', label: __('Add location', 'minpin'), icon: <IconPlus size={14} />, onClick: () => setRoute({ module: 'locations', view: 'new', params: {} }) }]}
      toolbar={(
        <FilterBar
          searchValue={search}
          searchPlaceholder={__('Search locations…', 'minpin')}
          onSearchChange={setSearch}
        />
      )}
    >
      <EntityListView<LocationEntity>
        columns={columns}
        leadLabel={_x('Name', 'of a service, location or view', 'minpin')}
        lead={(loc) => ({
          media: <span className="cat-tile" aria-hidden="true"><IconMapPin size={18} /></span>,
          title: loc.name,
          href: buildHref({ module: 'locations', view: 'edit', entityId: loc.id }),
        })}
        toolbar={<StatusTabs value={status} onChange={setStatus} counts={counts} />}
        rows={rows}
        total={total}
        isLoading={isLoading}
        failed={isError && !data && { error, onRetry: () => void refetch(), isRetrying: isFetching }}
        isRefreshing={isPlaceholderData}
        onRowClick={(row) => setRoute({ module: 'locations', view: 'edit', entityId: row.id })}
        search={search ? { onClear: () => setSearch('') } : undefined}
        emptyIcon={IconMapPin}
        emptyTitle={status !== 'all' ? __('No locations match', 'minpin') : __('No locations yet', 'minpin')}
        emptyDescription={status !== 'all' ? __('Choose another status.', 'minpin') : __('Add your first location where services are offered.', 'minpin')}
        emptyAction={status !== 'all' ? undefined : { label: __('Add location', 'minpin'), onClick: () => setRoute({ module: 'locations', view: 'new', params: {} }) }}
        rowActions={(row) =>
          row.status_enum === 'trashed'
            ? [{ id: 'restore', label: __('Restore', 'minpin'), onSelect: () => restore(row) }]
            : [
                { id: 'edit', label: __('Edit', 'minpin'), onSelect: () => setRoute({ module: 'locations', view: 'edit', entityId: row.id }) },
                { id: 'delete', label: __('Delete', 'minpin'), destructive: true, dividerBefore: true, onSelect: () => setDeleteTarget(row) },
              ]
        }
        rowActionsLabel={(row) => row.name}
      />
      {deleteTarget && (
        <DeleteToTrashDialog
          of={{ location_id: deleteTarget.id }}
          title={__('Delete location', 'minpin')}
          message={sprintf(__('"%s" moves to Trashed. Customers can no longer choose it, and you can restore it later.', 'minpin'), deleteTarget.name)}
          isDeleting={deleteLocation.isPending}
          onConfirm={handleDelete}
          onCancel={() => setDeleteTarget(null)}
        />
      )}
    </Page>
  );
}
