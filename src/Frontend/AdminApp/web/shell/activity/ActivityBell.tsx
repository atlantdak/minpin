// src/Frontend/AdminApp/web/shell/activity/ActivityBell.tsx
//
// The top bar's bell: bookings the viewer hasn't opened yet,
// cancellations and payments, with a per-user choice of what to show.
// Mounted in BOTH AppTopBar (desktop/tablet) and AppHeader (phone) slots by
// AppShell.tsx, gated there on minpin_read_bookings — this component assumes
// the viewer already has that capability.
import React, { useRef, useState } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { Popover } from '@web/components/overlay/Popover';
import { Button } from '@web/components/ui/Button';
import { IconArrowLeft, IconBell } from '@web/components/ui/Icons';
import { useMediaQuery } from '@web/hooks/useMediaQuery';
import { useBootPayload } from '@web/providers/BootProvider';
import { useSetRoute } from '@web/router/RouterProvider';
import { useDirtyNavigation } from '@web/providers/DirtyNavigationContext';
import {
  useInvalidateActivity,
  useMarkActivityRead,
  useActivity,
} from '@/features/activity/useActivity';
import { useMutatePreferences, usePreferences } from '@core/queries/usePreferences';
import type { ActivityItem, ActivityType } from '@core/schemas/activity.schema';
import { formatActivityTime } from './formatActivityTime';
import { activityItemTitle, activityItemSubtitle } from './activityPresentation';

type PanelView = 'list' | 'settings';

/** Order matches the brief's checkbox list: New bookings, Cancellations, Payments. */
const TYPE_TOGGLES: ReadonlyArray<{ key: ActivityType; label: string }> = [
  { key: 'booking_new', label: __('New bookings', 'minpin') },
  { key: 'booking_cancelled', label: __('Cancellations', 'minpin') },
  { key: 'booking_paid', label: __('Payments', 'minpin') },
];

export function ActivityBell() {
  const boot = useBootPayload();
  const setRoute = useSetRoute();
  const { requestNavigation } = useDirtyNavigation();
  const triggerRef = useRef<HTMLButtonElement>(null);
  const [open, setOpen] = useState(false);
  const [view, setView] = useState<PanelView>('list');
  // Popover already hands the phone sheet Dialog's own title (= panelLabel,
  // below) — showing the panel's OWN title too would read "Activity"
  // twice stacked on top of each other. Desktop/tablet Popover has no title
  // chrome of its own, so this is the only place that title ever shows there.
  const isPhoneSheet = useMediaQuery('(max-width: 767px)');

  const { data } = useActivity();
  const markRead = useMarkActivityRead();
  const invalidateActivity = useInvalidateActivity();
  const preferences = usePreferences();
  const mutatePreferences = useMutatePreferences();

  const unreadCount = data?.unread_count ?? 0;
  // The feed hands back unread items only — a activity event the viewer has
  // opened (or covered with "Mark all as read") leaves the list on the next
  // payload. The read/unread styling below is kept for the brief moment a
  // cached payload still carries a read row.
  const items = data?.items ?? [];
  // The server leaves out the types the viewer's capabilities do not open.
  const showsPayments = data?.types.booking_paid !== undefined;
  const toggles = TYPE_TOGGLES.filter(({ key }) => key !== 'booking_paid' || showsPayments);
  const locale = boot.env.localeBcp47 ?? 'en-US';

  function close() {
    setOpen(false);
    setView('list');
  }

  function handleItemClick(item: ActivityItem) {
    markRead.mutate({ keys: [item.key] });
    close();
    // Through the unsaved-changes guard, like every Link.
    requestNavigation(() => setRoute({ module: 'bookings', view: 'detail', entityId: item.booking_id }));
  }

  function handleMarkAllRead() {
    markRead.mutate({ all: true });
  }

  function handleSeeAll() {
    close();
    // Through the unsaved-changes guard, like every Link.
    requestNavigation(() => setRoute({ module: 'activity', view: 'list' }));
  }

  function handleToggleType(key: ActivityType, checked: boolean) {
    const current = preferences.data?.activityTypes ?? {};
    mutatePreferences.mutate(
      { activityTypes: { ...current, [key]: checked } },
      { onSuccess: () => invalidateActivity() },
    );
  }

  const badgeLabel = unreadCount > 99 ? '99+' : String(unreadCount);
  const triggerLabel = unreadCount > 0
    ? sprintf(__('Activity, %d unread', 'minpin'), unreadCount)
    : __('Activity', 'minpin');
  const panelLabel = view === 'settings' ? __('Activity settings', 'minpin') : __('Activity', 'minpin');

  return (
    <span className="activity-bell-root">
      <button
        ref={triggerRef}
        type="button"
        className="activity-bell__trigger"
        aria-label={triggerLabel}
        onClick={() => setOpen((v) => !v)}
      >
        <IconBell size={18} />
        {unreadCount > 0 && (
          <span className="activity-bell__badge" aria-hidden="true">{badgeLabel}</span>
        )}
      </button>
      <Popover open={open} onClose={close} anchorRef={triggerRef} placement="bottom-end" label={panelLabel}>
        <div className="activity-panel">
          {view === 'list' ? (
            <>
              <div className="activity-panel__header">
                {!isPhoneSheet && <span className="activity-panel__title">{__('Activity', 'minpin')}</span>}
                {items.length > 0 && (
                  <Button
                    variant="ghost"
                    size="sm"
                    onClick={handleMarkAllRead}
                    disabled={markRead.isPending || unreadCount === 0}
                  >
                    {__('Mark all as read', 'minpin')}
                  </Button>
                )}
              </div>
              <div className="activity-panel__list">
                {items.length === 0 ? (
                  <div className="activity-panel__empty">
                    <p className="activity-panel__empty-title">{__("You're all caught up", 'minpin')}</p>
                    <p className="activity-panel__empty-body">
                      {showsPayments
                        ? __('New bookings, cancellations and payments will show up here.', 'minpin')
                        : __('New bookings and cancellations will show up here.', 'minpin')}
                    </p>
                  </div>
                ) : (
                  items.map((item) => {
                    const subtitle = activityItemSubtitle(item);
                    return (
                      <button
                        key={item.key}
                        type="button"
                        className="activity-item"
                        onClick={() => handleItemClick(item)}
                      >
                        <span
                          className={`activity-item__dot${item.read ? '' : ' activity-item__dot--unread'}`}
                          aria-hidden="true"
                        />
                        <span className="activity-item__body">
                          <span className={`activity-item__title${item.read ? '' : ' activity-item__title--unread'}`}>
                            {activityItemTitle(item)}
                          </span>
                          {subtitle && <span className="activity-item__subtitle">{subtitle}</span>}
                        </span>
                        <span className="activity-item__time">
                          {formatActivityTime(item.occurred_at_gmt, locale)}
                        </span>
                      </button>
                    );
                  })
                )}
              </div>
              <div className="activity-panel__footer">
                <button
                  type="button"
                  className="activity-panel__settings-link"
                  onClick={() => setView('settings')}
                >
                  {__('Activity settings', 'minpin')}
                </button>
                <button
                  type="button"
                  className="activity-panel__settings-link activity-panel__see-all"
                  onClick={handleSeeAll}
                >
                  {__('See all', 'minpin')}
                </button>
              </div>
            </>
          ) : (
            <div className="activity-settings">
              <div className="activity-panel__header">
                <span className="activity-settings__header-left">
                  <button
                    type="button"
                    className="activity-settings__back"
                    aria-label={__('Back', 'minpin')}
                    onClick={() => setView('list')}
                  >
                    <IconArrowLeft size={16} />
                  </button>
                  {!isPhoneSheet && (
                    <span className="activity-panel__title">{__('Activity settings', 'minpin')}</span>
                  )}
                </span>
              </div>
              <div className="activity-settings__list">
                {toggles.map(({ key, label }) => {
                  const checked = preferences.data?.activityTypes?.[key] ?? true;
                  return (
                    <label key={key} className="activity-settings__row">
                      <input
                        type="checkbox"
                        checked={checked}
                        onChange={(e) => handleToggleType(key, (e.target as HTMLInputElement).checked)}
                      />
                      <span>{label}</span>
                    </label>
                  );
                })}
              </div>
            </div>
          )}
        </div>
      </Popover>
    </span>
  );
}
