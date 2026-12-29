// src/Frontend/AdminApp/web/features/employees/EmployeesList.tsx
import React, { useState } from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Page } from '@web/components/layout/Page';
import { EntityListView, type Column } from '@web/components/patterns/EntityListView';
import { FilterBar } from '@web/components/patterns/FilterBar';
import { EntityStatusBadge } from '@web/components/feedback/EntityStatusBadge';
import { useEmployees, useCreateEmployee, useDeleteEmployee, useUpdateEmployee } from './employee-queries';
import { useBuildHref, useSetRoute } from '@web/router/RouterProvider';
import { useAddressState } from '@web/router/useAddressState';
import { StatusTabs, STATUS_PARAM, statusFilterOf, type StatusFilter } from '@web/features/catalog/StatusTabs';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { DeleteToTrashDialog } from '@web/features/catalog/DeleteToTrashDialog';
import { ConfirmDialog } from '@web/components/feedback/ConfirmDialog';
import type { EmployeeEntity } from '@core/schemas/employees.schema';
import { IconUsers, IconPlus } from '@web/components/ui/Icons';
import { useCan } from '@web/capabilities/useCan';
import { Avatar } from '@web/components/ui/Avatar';
import { Button } from '@web/components/ui/Button';
import { namesFor, useEmployeeLocations, useLocationNames, useServiceNames } from '@web/features/catalog/catalog-queries';
import { listNames, statusCounts } from '@core/catalog/facts';
import { useIsScopedViewer } from '@web/capabilities/useScopedViewer';

export function EmployeesList() {
  const setRoute = useSetRoute();
  const buildHref = useBuildHref();
  const { addNotice } = useAppNotices();
  const [shown, show] = useAddressState({ search: '', status: 'all' });
  const { search } = shown;
  const status = statusFilterOf(shown.status);
  const setSearch = (next: string) => show({ search: next });
  const setStatus = (next: StatusFilter) => show({ status: next });
  const [deleteTarget, setDeleteTarget] = useState<EmployeeEntity | null>(null);
  // A scoped viewer (Appointment Employee) works on their own record only: the edit context
  // returns exactly that record (EmployeesController::ownRecordList), and they may not create,
  // delete or re-status employees — those requests are a 403. A branch manager also reads the
  // people of their locations there; only the own row carries the account link.
  const scoped = useIsScopedViewer();
  const byLocation = useCan('minpin_read_location_bookings');
  const branch = scoped && byLocation;
  const isColleague = (row: EmployeeEntity) => branch && row.wp_user_id == null;
  const canReadContacts = useCan('minpin_read_employee_contacts');

  const params: Record<string, string | number | boolean | undefined> = {};
  if (scoped) {
    // The view context is the public catalogue of every colleague, none of whom they may open.
    params.context = 'edit';
    if (branch && search) params.search = search;
  } else {
    if (search) params.search = search;
    if (status !== 'all') params.status = STATUS_PARAM[status];
  }

  const { data, isLoading, isPlaceholderData, isError, error, isFetching, refetch } = useEmployees(params, { keepRows: true });
  const deleteEmployee = useDeleteEmployee();
  const updateEmployee = useUpdateEmployee();
  const createEmployee = useCreateEmployee();

  const restore = (row: EmployeeEntity) =>
    updateEmployee.mutate(
      { id: row.id, data: { status: 'draft' } },
      {
        onSuccess: () => addNotice('success', sprintf(__('"%s" restored as inactive. Open it and turn it on when you are ready.', 'minpin'), row.name)),
        onError: (err) => addNotice('error', err.message),
      },
    );

  const duplicate = (row: EmployeeEntity) =>
    createEmployee.mutate(
      { copy_from: row.id },
      {
        onSuccess: (created) => {
          addNotice('success', __('A copy was made with the same services and week. It is inactive until you check it.', 'minpin'));
          setRoute({ module: 'employees', view: 'edit', entityId: created.id });
        },
        onError: (err) => addNotice('error', err.message),
      },
    );

  const counts = statusCounts(useEmployees(scoped ? params : {}).data);
  const serviceName = useServiceNames();
  const locationName = useLocationNames();
  const workplaces = useEmployeeLocations().data;

  const rows = data?.items ?? [];
  const total = data?.totalItems ?? rows.length;

  const handleDelete = () => {
    if (!deleteTarget) return;
    deleteEmployee.mutate(deleteTarget.id, {
      onSuccess: () => {
        addNotice('success', sprintf(__('"%s" deleted', 'minpin'), deleteTarget.name));
        setDeleteTarget(null);
      },
      onError: (err) => addNotice('error', err.message),
    });
  };

  // Email and phone reach a holder of minpin_read_employee_contacts, and a scoped viewer on their
  // own record (shown while it is the only row); otherwise they would read "—" whatever is stored.
  const showContacts = canReadContacts || (scoped && rows.length > 0 && rows.every((e) => e.has_email_phone));
  const columns: Column<EmployeeEntity>[] = [
    ...(showContacts ? [
      { key: 'phone', label: __('Phone', 'minpin'), render: (e: EmployeeEntity) => (e.phone ? <a className="cat-link" href={`tel:${e.phone}`} onClick={(ev) => ev.stopPropagation()}>{e.phone}</a> : '\u2014') },
    ] : []),
    { key: 'services', label: __('Services', 'minpin'), render: (e) => listNames(namesFor(e.services, serviceName)) },
    // A branch manager is not told where else a colleague works (BranchSchedule: "Busy elsewhere").
    ...(branch ? [] : [{
      key: 'places',
      label: __('Works at', 'minpin'),
      render: (e: EmployeeEntity) => listNames(namesFor(workplaces?.get(e.id) ?? [], locationName)),
    }]),
    { key: 'status', label: __('Status', 'minpin'), card: 'badge', render: (e) => <EntityStatusBadge status={e.status_enum} /> },
  ];

  const openHours = (row: EmployeeEntity) =>
    setRoute({ module: 'schedules', view: 'editor', params: { employee: String(row.id) } });
  const hoursItem = (row: EmployeeEntity) =>
    [{ id: 'hours', label: __('Working hours', 'minpin'), onSelect: () => openHours(row) }];

  return (
    <Page
      title={__('Employees', 'minpin')}
      subtitle={!data ? undefined : sprintf(_n('%d employee', '%d employees', total, 'minpin'), total)}
      breadcrumbs={[{ label: __('Overview', 'minpin'), to: { module: 'home' } }, { label: __('Employees', 'minpin') }]}
      primaryActions={scoped ? [] : [{ id: 'new', label: __('Add employee', 'minpin'), icon: <IconPlus size={14} />, onClick: () => setRoute({ module: 'employees', view: 'new', params: {} }) }]}
      toolbar={scoped && !branch ? undefined : (
        <FilterBar
          searchValue={search}
          searchPlaceholder={__('Search employees…', 'minpin')}
          onSearchChange={setSearch}
        />
      )}
    >
      <EntityListView<EmployeeEntity>
        columns={columns}
        leadLabel={__('Employee', 'minpin')}
        lead={(e) => ({
          media: <Avatar name={e.name} src={e.avatar_url} size="md" />,
          title: e.name,
          sub: (showContacts && e.email) || e.bio,
          href: buildHref({ module: 'employees', view: 'edit', entityId: e.id }),
        })}
        toolbar={scoped ? undefined : <StatusTabs value={status} onChange={setStatus} counts={counts} />}
        rowExtra={(row) => row.status_enum !== 'trashed' && (
          <Button variant="outline" size="sm" aria-label={`${__('Hours', 'minpin')} ${row.name}`} onClick={() => openHours(row)}>
            {__('Hours', 'minpin')}
          </Button>
        )}
        rows={rows}
        total={total}
        isLoading={isLoading}
        failed={isError && !data && { error, onRetry: () => void refetch(), isRetrying: isFetching }}
        isRefreshing={isPlaceholderData}
        onRowClick={(row) => setRoute({ module: 'employees', view: 'edit', entityId: row.id })}
        search={search ? { onClear: () => setSearch('') } : undefined}
        emptyIcon={IconUsers}
        emptyTitle={status !== 'all' ? __('No employees match', 'minpin') : __('No employees yet', 'minpin')}
        emptyDescription={status !== 'all' ? __('Choose another status.', 'minpin') : scoped ? __('Your account is not linked to an employee. Ask an administrator to link it.', 'minpin') : __('Add your first employee to start managing their schedule.', 'minpin')}
        emptyAction={status !== 'all' ? undefined : scoped ? undefined : { label: __('Add employee', 'minpin'), onClick: () => setRoute({ module: 'employees', view: 'new', params: {} }) }}
        rowActions={(row) =>
          scoped
            ? [
                { id: 'edit', label: isColleague(row) ? __('View', 'minpin') : __('Edit', 'minpin'), onSelect: () => setRoute({ module: 'employees', view: 'edit', entityId: row.id }) },
                ...hoursItem(row),
              ]
            : row.status_enum === 'trashed'
            ? [{ id: 'restore', label: __('Restore', 'minpin'), onSelect: () => restore(row) }]
            : [
                { id: 'edit', label: __('Edit', 'minpin'), onSelect: () => setRoute({ module: 'employees', view: 'edit', entityId: row.id }) },
                ...hoursItem(row),
                { id: 'duplicate', label: __('Duplicate', 'minpin'), onSelect: () => duplicate(row) },
                { id: 'delete', label: __('Delete', 'minpin'), destructive: true, dividerBefore: true, onSelect: () => setDeleteTarget(row) },
              ]
        }
        rowActionsLabel={(row) => row.name}
      />
      {deleteTarget && (
        <DeleteToTrashDialog
          of={{ employee_id: deleteTarget.id }}
          title={__('Delete employee', 'minpin')}
          message={sprintf(__('"%s" moves to Trashed. Customers can no longer choose them, and you can restore them later.', 'minpin'), deleteTarget.name)}
          isDeleting={deleteEmployee.isPending}
          onConfirm={handleDelete}
          onCancel={() => setDeleteTarget(null)}
        />
      )}
    </Page>
  );
}
