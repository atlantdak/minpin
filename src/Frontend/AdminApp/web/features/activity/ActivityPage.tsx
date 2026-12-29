// src/Frontend/AdminApp/web/features/activity/ActivityPage.tsx
//
// Full history: every activity event, read ones included, one list split by
// day (no tabs, no filters) — read rows are just visually muted, the
// same dot/weight language the bell already uses. Unlike the bell's feed
// (unread only, items disappear once read), a row here stays put and simply
// becomes muted once its key is marked read.
import React, { useState } from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Page } from '@web/components/layout/Page';
import { LoadError } from '@web/components/feedback/LoadError';
import { Pagination } from '@web/components/patterns/Pagination';
import { EmptyState } from '@web/components/feedback/EmptyState';
import { useBootPayload } from '@web/providers/BootProvider';
import { useCan } from '@web/capabilities/useCan';
import { useSetRoute } from '@web/router/RouterProvider';
import { pageOf, useAddressState } from '@web/router/useAddressState';
import { useDirtyNavigation } from '@web/providers/DirtyNavigationContext';
import {
  useActivity,
  useActivityHistory,
  useMarkActivityRead,
  useInvalidateActivityHistory,
} from '@/features/activity/useActivity';
import { IconCalendarPlus, IconCalendarX2, IconCheck, IconCreditCard } from '@web/components/ui/Icons';
import type { ActivityItem, ActivityType } from '@core/schemas/activity.schema';
import { activityItemTitle, activityItemSubtitle } from '@web/shell/activity/activityPresentation';

import { activityClock, groupActivityByDay } from './activityDays';

const TYPE_ICON: Record<ActivityType, typeof IconCheck> = {
  booking_new: IconCalendarPlus,
  booking_cancelled: IconCalendarX2,
  booking_paid: IconCreditCard,
};

const DEFAULT_PER_PAGE = 25;
const SKELETON_ROWS = [0, 1, 2, 3, 4];

export function ActivityPage() {
  const boot = useBootPayload();
  const setRoute = useSetRoute();
  const { requestNavigation } = useDirtyNavigation();
  const showsPayments = useCan('minpin_read_payments');
  const locale = boot.env.localeBcp47 ?? 'en-US';

  const [shown, show] = useAddressState({ paged: '1' });
  const page = pageOf(shown.paged);
  const setPage = (next: number) => show({ paged: String(next) });
  const [perPage, setPerPage] = useState(DEFAULT_PER_PAGE);

  const { data, isLoading, isError, error, isFetching, refetch } = useActivityHistory(page, perPage);
  const markRead = useMarkActivityRead();
  const invalidateHistory = useInvalidateActivityHistory();

  const timeZone = boot.env.timezone ?? 'UTC';
  // The bell's own feed (one shared request): the count covers every page, not this one.
  const unread = useActivity().data?.unread_count ?? 0;

  const items = data?.items ?? [];
  const total = data?.total ?? 0;
  const totalPages = data?.total_pages ?? 1;

  function handleItemClick(item: ActivityItem) {
    markRead.mutate({ keys: [item.key] });
    // Through the unsaved-changes guard, like every Link — the row itself
    // stays in the list and just becomes muted once the mutation resolves
    // and this page's query is refetched/invalidated.
    requestNavigation(() => setRoute({ module: 'bookings', view: 'detail', entityId: item.booking_id }));
  }

  function handleMarkAllRead() {
    markRead.mutate({ all: true }, { onSuccess: () => invalidateHistory() });
  }

  function handlePageSizeChange(size: number) {
    setPerPage(size);
    setPage(1);
  }

  return (
    <Page
      title={__('Activity', 'minpin')}
      subtitle={unread > 0 ? sprintf(_n('%d unread', '%d unread', unread, 'minpin'), unread) : undefined}
      breadcrumbs={[
        { label: __('Overview', 'minpin'), to: { module: 'home', view: 'overview' } },
        { label: __('Activity', 'minpin') },
      ]}
      secondaryActions={[
        {
          id: 'mark-all-read',
          label: __('Mark all as read', 'minpin'),
          icon: <IconCheck size={18} />,
          onClick: handleMarkAllRead,
          disabled: markRead.isPending,
        },
      ]}
    >
      {isError ? (
        <LoadError error={error} onRetry={() => void refetch()} isRetrying={isFetching} />
      ) : (
        <div className="activity-history">
          {isLoading ? (
            <div className="activity-history__list" aria-hidden="true">
              {SKELETON_ROWS.map((i) => (
                <div key={i} className="activity-item activity-item--sk">
                  <span className="activity-item__dot" />
                  <span className="activity-item__body">
                    <span className="sk-block" style={{ height: 14, width: '60%' }} />
                    <span className="sk-block" style={{ height: 12, width: '40%', marginTop: 4 }} />
                  </span>
                  <span className="sk-block activity-item__time-sk" />
                </div>
              ))}
            </div>
          ) : items.length === 0 ? (
            <div className="activity-history__empty">
              <EmptyState
                pose="wave"
                title={__('No activity yet', 'minpin')}
                description={showsPayments
                  ? __('New bookings, cancellations and payments will show up here.', 'minpin')
                  : __('New bookings and cancellations will show up here.', 'minpin')}
              />
            </div>
          ) : (
            <div className="activity-history__list">
              {groupActivityByDay(items, { timeZone, locale, now: new Date() }).map((day) => (
                <section key={day.key} aria-labelledby={`activity-${day.key}`}>
                  <h2 id={`activity-${day.key}`} className="activity-day">{day.title}</h2>
                  <ul className="activity-rows">
                    {day.items.map((item) => {
                      const subtitle = activityItemSubtitle(item);
                      const Icon = TYPE_ICON[item.type];
                      return (
                        <li key={item.key}>
                          <button type="button" className="activity-item" onClick={() => handleItemClick(item)}>
                            <span className={`activity-ico activity-ico--${item.type}`} aria-hidden="true"><Icon size={18} /></span>
                            <span className="activity-item__body">
                              <span className={`activity-item__title${item.read ? '' : ' activity-item__title--unread'}`}>
                                {activityItemTitle(item)}
                                {!item.read && <span className="sr-only">, {__('unread', 'minpin')}</span>}
                              </span>
                              {subtitle && <span className="activity-item__subtitle">{subtitle}</span>}
                            </span>
                            <span className="activity-item__time">{activityClock(item.occurred_at_gmt, timeZone)}</span>
                            <span
                              className={`activity-item__dot${item.read ? '' : ' activity-item__dot--unread'}`}
                              aria-hidden="true"
                            />
                          </button>
                        </li>
                      );
                    })}
                  </ul>
                </section>
              ))}
            </div>
          )}
        </div>
      )}
      {!isError && !isLoading && total > 0 && (
        <Pagination
          className="activity-history__pagination"
          page={page}
          pageCount={totalPages}
          totalItems={total}
          pageSize={perPage}
          onPageChange={setPage}
          onPageSizeChange={handlePageSizeChange}
        />
      )}
    </Page>
  );
}
