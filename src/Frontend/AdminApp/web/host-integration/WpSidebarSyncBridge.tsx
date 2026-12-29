// src/Frontend/AdminApp/web/host-integration/WpSidebarSyncBridge.tsx
import { useEffect, useRef } from 'react';
import { _n, sprintf } from '@wordpress/i18n';
import { useBootPayload } from '@web/providers/BootProvider';
import { useDirtyNavigation } from '@web/providers/DirtyNavigationContext';
import { useRoute, useSetRoute } from '@web/router/RouterProvider';
import { buildMenuItems, moduleStart } from '@web/shell/menuItems';
import { usePendingBookings } from '@web/shell/usePendingBookings';
import { wpSidebarSync } from './wpSidebarSync';

/** Makes the WordPress menu the navigation of the app: no reload, the open section marked, bookings to confirm counted. */
export function WpSidebarSyncBridge() {
  const { routing, viewer } = useBootPayload();
  const module = useRoute()?.module;
  const setRoute = useSetRoute();
  const { requestNavigation } = useDirtyNavigation();
  const items = buildMenuItems(routing.routeRegistry, viewer.capabilities);
  const pending = usePendingBookings(items.some((item) => item.moduleId === 'bookings'));

  const open = (moduleId: string): boolean => {
    const item = items.find((i) => i.moduleId === moduleId);
    if (!item) return false;
    requestNavigation(() => setRoute(moduleStart(item)));
    return true;
  };
  // setRoute() starts from the route it was made for, so a click needs the latest one.
  const latest = useRef(open);
  latest.current = open;
  useEffect(() => wpSidebarSync().installClickIntercept((moduleId) => latest.current(moduleId)), []);

  useEffect(() => {
    if (module) wpSidebarSync().setActive(module);
  }, [module]);

  useEffect(() => {
    wpSidebarSync().setCount('bookings', pending, sprintf(_n('%d to confirm', '%d to confirm', pending, 'minpin'), pending));
  }, [pending]);

  return null;
}
