// src/Frontend/AdminApp/web/shell/AppTabBar.tsx
import React, { useRef, useState } from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import { useBootPayload } from '@web/providers/BootProvider';
import { useIsScopedViewer } from '@web/capabilities/useScopedViewer';
import { useRoute } from '@web/router/RouterProvider';
import { Link } from '@web/router/Link';
import { Dialog } from '@web/components/overlay/Dialog';
import {
  IconArrowLeft,
  IconBell,
  IconLayoutGrid,
  IconLogOut,
  IconMoreHorizontal,
  IconPlus,
  IconUser,
} from '@web/components/ui/Icons';
import { mayCreate } from './command/buildCommandItems';
import { ScreenModeLink } from './ScreenModeLink';
import { ThemeSwitch } from './ThemeSwitch';
import { buildMenuItems, ICON_MAP, moduleStart, type MenuItem } from './menuItems';
import { usePendingBookings } from './usePendingBookings';

/** Modules with a tab of their own, when the viewer may open them; the rest is under "More". */
const TABS = ['home', 'bookings', 'customers'];

/** A form owns the bottom edge: its save bar stands there, and leaving goes through Back or Cancel. */
const FORM_VIEWS = ['new', 'edit'];

/**
 * The phone's navigation (<= 700px): Overview, Bookings, "+", Customers, More.
 * "+" starts a booking and shows only to those who may add one. "More" opens a
 * sheet with every other section the viewer may open, the theme, and what the
 * account menu holds on wider screens.
 */
export function AppTabBar() {
  const boot = useBootPayload();
  const route = useRoute();
  const scoped = useIsScopedViewer();
  const moreRef = useRef<HTMLButtonElement>(null);
  const [moreOpen, setMoreOpen] = useState(false);

  const { capabilities, currentUser } = boot.viewer;
  const all = buildMenuItems(boot.routing.routeRegistry, capabilities);
  const pending = usePendingBookings(all.some((item) => item.moduleId === 'bookings' && !item.hidden));

  if (route && FORM_VIEWS.includes(route.view)) return null;

  const tabs = TABS.map((id) => all.find((item) => item.moduleId === id && !item.hidden))
    .filter((item): item is MenuItem => item !== undefined);
  // Without Customers its place goes to Payments: that is an accountant's everyday screen.
  const payments = all.find((item) => item.moduleId === 'payments' && !item.hidden);
  if (payments && !tabs.some((item) => item.moduleId === 'customers')) tabs.push(payments);
  const rest = all.filter((item) => !item.hidden && !tabs.includes(item));
  const activity = all.find((item) => item.moduleId === 'activity');
  const bookings = tabs.find((item) => item.moduleId === 'bookings');
  const canAdd = bookings !== undefined
    && bookings.supportedViews.includes('new')
    && mayCreate('bookings', capabilities, scoped);
  const inMore = route !== null && !tabs.some((item) => item.moduleId === route.module);
  const close = () => setMoreOpen(false);

  const tab = (item: MenuItem) => {
    const Icon = ICON_MAP[item.icon] ?? IconLayoutGrid;
    return (
      <Link
        key={item.moduleId}
        to={moduleStart(item)}
        className="app-tabs__tab"
        aria-current={route?.module === item.moduleId ? 'page' : undefined}
      >
        <Icon size={20} />
        <span className="app-tabs__label">{item.label}</span>
        {item.moduleId === 'bookings' && pending > 0 && (
          <span className="menu-dot">
            <span className="sr-only">, {sprintf(_n('%d to confirm', '%d to confirm', pending, 'minpin'), pending)}</span>
          </span>
        )}
      </Link>
    );
  };
  const before = tabs.filter((item) => item.moduleId !== 'customers');
  const after = tabs.filter((item) => item.moduleId === 'customers');

  return (
    <>
      <nav className="app-tabs" aria-label={__('Primary navigation', 'minpin')}>
        {before.map(tab)}
        {canAdd && (
          <Link
            to={{ module: 'bookings', view: 'new', tab: null, entityId: null, params: {} }}
            className="app-tabs__add"
            aria-label={__('New booking', 'minpin')}
          >
            <IconPlus size={22} />
          </Link>
        )}
        {after.map(tab)}
        <button
          ref={moreRef}
          type="button"
          className="app-tabs__tab"
          aria-haspopup="dialog"
          aria-expanded={moreOpen}
          data-current={inMore || undefined}
          onClick={() => setMoreOpen(true)}
        >
          <IconMoreHorizontal size={20} />
          <span className="app-tabs__label">{__('More', 'minpin')}</span>
        </button>
      </nav>

      <Dialog open={moreOpen} onClose={close} title={__('More', 'minpin')} returnFocusRef={moreRef}>
        <div className="more">
          {rest.length > 0 && (
            <div className="more__grid">
              {rest.map((item) => {
                const Icon = ICON_MAP[item.icon] ?? IconLayoutGrid;
                return (
                  <Link
                    key={item.moduleId}
                    to={moduleStart(item)}
                    className="more__card"
                    aria-current={route?.module === item.moduleId ? 'page' : undefined}
                    onClick={close}
                  >
                    <Icon size={20} />
                    <span>{item.label}</span>
                  </Link>
                );
              })}
            </div>
          )}
          <div className="more__theme">
            <span>{__('Theme', 'minpin')}</span>
            <ThemeSwitch />
          </div>
          <div className="more__links">
            {activity && (
              <Link to={moduleStart(activity)} className="more__link" onClick={close}>
                <IconBell size={18} />
                <span>{__('All activity', 'minpin')}</span>
              </Link>
            )}
            <a className="more__link" href={boot.env.profileUrl}>
              <IconUser size={18} />
              <span className="more__account">
                <span>{__('Your profile', 'minpin')}</span>
                <small>{[currentUser.name, currentUser.email].filter(Boolean).join(', ')}</small>
              </span>
            </a>
            <ScreenModeLink className="more__link" />
            {boot.env.layoutMode === 'standalone' && boot.env.dashboardUrl && (
              <a className="more__link" href={boot.env.dashboardUrl}>
                <IconArrowLeft size={18} />
                <span>{__('Back to WordPress', 'minpin')}</span>
              </a>
            )}
            <a className="more__link" href={boot.env.logoutUrl}>
              <IconLogOut size={18} />
              <span>{__('Log out', 'minpin')}</span>
            </a>
          </div>
        </div>
      </Dialog>
    </>
  );
}
