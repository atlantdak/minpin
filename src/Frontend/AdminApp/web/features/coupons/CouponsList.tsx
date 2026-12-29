// src/Frontend/AdminApp/web/features/coupons/CouponsList.tsx
import React, { useState } from 'react';
import { __, sprintf, _n } from '@wordpress/i18n';
import { Page } from '@web/components/layout/Page';
import { LoadError } from '@web/components/feedback/LoadError';
import { EntityListView, type Column } from '@web/components/patterns/EntityListView';
import { FilterBar } from '@web/components/patterns/FilterBar';
import { Badge, type BadgeTone } from '@web/components/ui/Badge';
import { MoneyDisplay } from '@web/components/ui/MoneyDisplay';
import { useRestClient } from '@web/providers/RestClientProvider';
import { useBootPayload } from '@web/providers/BootProvider';
import { useCoupons } from '@core/queries/useCoupons';
import { useDeleteCoupon } from './coupon-queries';
import { useBuildHref, useSetRoute } from '@web/router/RouterProvider';
import { pageOf, useAddressState } from '@web/router/useAddressState';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { ConfirmDialog } from '@web/components/feedback/ConfirmDialog';
import type { CouponEntity } from '@core/schemas/coupons.schema';
import { IconTag, IconPlus } from '@web/components/ui/Icons';

import { namesFor, useServiceNames } from '@web/features/catalog/catalog-queries';
import { couponState, listNames, usageLabel, type CouponState } from '@core/catalog/facts';
import { formatSiteLongDate, utcIsoToSiteWallTime } from '@core/time/siteTime';

const PER_PAGE = 20;

const STATE_BADGE: Record<CouponState, { tone: BadgeTone; label: string }> = {
  active: { tone: 'success', label: __('Active', 'minpin') },
  expired: { tone: 'neutral', label: __('Expired', 'minpin') },
  'used-up': { tone: 'warning', label: __('Used up', 'minpin') },
};

export function CouponsList() {
  const client = useRestClient();
  const { settingsSummary, env } = useBootPayload();
  const siteCurrency = settingsSummary.currency ?? 'USD';
  const locale = env.localeBcp47 ?? 'en-US';
  const today = utcIsoToSiteWallTime(new Date().toISOString(), env.timezone).date;
  const serviceName = useServiceNames();
  const setRoute = useSetRoute();
  const buildHref = useBuildHref();
  const { addNotice } = useAppNotices();
  const deleteCoupon = useDeleteCoupon();
  const [deleteTarget, setDeleteTarget] = useState<CouponEntity | null>(null);

  const [shown, show] = useAddressState({ search: '', paged: '1' });
  const { search } = shown;
  const page = pageOf(shown.paged);
  const setPage = (next: number) => show({ paged: String(next) });

  const onSearchChange = (v: string) => show({ search: v, paged: '1' });

  const params: Record<string, string | number | boolean | undefined> = { per_page: PER_PAGE, page };
  if (search) params.search = search;

  const { data, isLoading, isPlaceholderData, isError, error, isFetching, refetch } = useCoupons(client, params, { keepRows: true });
  const rows = data?.items ?? [];
  const total = data?.totalItems ?? rows.length;
  const totalPages = data?.totalPages ?? 1;

  const handleDelete = () => {
    if (!deleteTarget) return;
    deleteCoupon.mutate(
      { id: deleteTarget.id, force: true },
      {
        onSuccess: () => {
          addNotice('success', sprintf(__('"%s" deleted', 'minpin'), deleteTarget.code));
          setDeleteTarget(null);
        },
        onError: (err) => addNotice('error', err.message),
      },
    );
  };

  const copyCode = async (code: string) => {
    try {
      await navigator.clipboard.writeText(code);
      addNotice('success', sprintf(__('%s copied', 'minpin'), code));
    } catch {
      addNotice('error', __('The code could not be copied. Select it in the list instead.', 'minpin'));
    }
  };

  const appliesTo = (c: CouponEntity) =>
    c.service_ids.length === 0 ? __('Every service', 'minpin') : listNames(namesFor(c.service_ids, serviceName));

  const columns: Column<CouponEntity>[] = [
    {
      key: 'discount',
      label: __('Discount', 'minpin'),
      render: (c) => (
        <span className="cat-strong">
          {c.discount_type === 'percentage'
            ? `${Number(c.amount)}%`
            : <MoneyDisplay amount={String(c.amount ?? '0')} currency={c.currency || siteCurrency} />}
          {' '}{__('off', 'minpin')}
        </span>
      ),
    },
    { key: 'applies', label: __('Applies to', 'minpin'), render: appliesTo },
    {
      key: 'usage',
      label: __('Used', 'minpin'),
      render: (c) => <span className="tabular-nums">{usageLabel(c.usage_count ?? 0, c.max_usage)}</span>,
    },
    {
      key: 'expires',
      label: __('Expires', 'minpin'),
      // A calendar date without a time: read and printed as UTC, so no zone can shift it.
      render: (c) => (c.date_expires ? formatSiteLongDate(`${c.date_expires.slice(0, 10)}T00:00:00Z`, 'UTC', locale) : __('Never', 'minpin')),
    },
    {
      key: 'status',
      label: __('Status', 'minpin'),
      card: 'badge',
      render: (c) => {
        const state = couponState(c, today);
        return <Badge tone={STATE_BADGE[state].tone} withDot>{STATE_BADGE[state].label}</Badge>;
      },
    },
  ];

  return (
    <Page
      title={__('Coupons', 'minpin')}
      subtitle={isLoading || isError ? undefined : sprintf(_n('%d coupon', '%d coupons', total, 'minpin'), total)}
      breadcrumbs={[{ label: __('Overview', 'minpin'), to: { module: 'home' } }, { label: __('Coupons', 'minpin') }]}
      primaryActions={[{ id: 'new', label: __('Add coupon', 'minpin'), icon: <IconPlus size={14} />, onClick: () => setRoute({ module: 'coupons', view: 'new', params: {} }) }]}
      toolbar={(
        <FilterBar
          searchValue={search}
          searchPlaceholder={__('Search coupons…', 'minpin')}
          onSearchChange={onSearchChange}
        />
      )}
    >
      {isError ? (
        <LoadError error={error} onRetry={() => void refetch()} isRetrying={isFetching} />
      ) : (
        <EntityListView<CouponEntity>
          columns={columns}
          leadLabel={__('Code', 'minpin')}
          lead={(c) => ({
            title: <span className="cat-lead__name--code">{c.code}</span>,
            sub: c.description,
            href: buildHref({ module: 'coupons', view: 'edit', entityId: c.id }),
          })}
          search={search ? { onClear: () => onSearchChange('') } : undefined}
          rows={rows}
          total={total}
          isLoading={isLoading}
          isRefreshing={isPlaceholderData}
          onRowClick={(row) => setRoute({ module: 'coupons', view: 'edit', entityId: row.id })}
          emptyIcon={IconTag}
          emptyTitle={__('No coupons yet', 'minpin')}
          emptyDescription={__('Create a coupon to offer discounts at checkout.', 'minpin')}
          emptyAction={{ label: __('Add coupon', 'minpin'), onClick: () => setRoute({ module: 'coupons', view: 'new', params: {} }) }}
          rowActions={(row) => [
            { id: 'edit', label: __('Edit', 'minpin'), onSelect: () => setRoute({ module: 'coupons', view: 'edit', entityId: row.id }) },
            { id: 'copy', label: __('Copy code', 'minpin'), onSelect: () => void copyCode(row.code) },
            { id: 'delete', label: __('Delete', 'minpin'), destructive: true, dividerBefore: true, onSelect: () => setDeleteTarget(row) },
          ]}
          rowActionsLabel={(row) => row.code}
          pagination={{ page, pageSize: PER_PAGE, onChange: setPage, totalPages }}
        />
      )}
      <ConfirmDialog
        isOpen={!!deleteTarget}
        title={__('Delete coupon', 'minpin')}
        message={sprintf(/* translators: %s: coupon code. */ __('Delete the coupon “%s”? This cannot be undone.', 'minpin'), deleteTarget?.code ?? '')}
        confirmLabel={deleteCoupon.isPending ? __('Deleting…', 'minpin') : __('Delete', 'minpin')}
        destructive
        onConfirm={handleDelete}
        onCancel={() => setDeleteTarget(null)}
      />
    </Page>
  );
}
