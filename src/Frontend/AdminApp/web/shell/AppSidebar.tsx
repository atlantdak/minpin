// src/Frontend/AdminApp/web/shell/AppSidebar.tsx
import React from 'react';
import { __, _n, sprintf, _x } from '@wordpress/i18n';
import { useBootPayload } from '@web/providers/BootProvider';
import { useRoute } from '@web/router/RouterProvider';
import { useMediaQuery } from '@web/hooks/useMediaQuery';
import { Link } from '@web/router/Link';
import { BrandMark } from '@web/components/ui/BrandMark';
import { IconArrowLeft, IconLayoutGrid } from '@web/components/ui/Icons';
import { ThemeSwitch } from './ThemeSwitch';
import { buildMenuGroups, ICON_MAP, moduleStart } from './menuItems';
import { SHELL_RAIL } from './breakpoints';
import { usePendingBookings } from './usePendingBookings';

/**
 * The navigation from 701px up: icon + name, or a rail of icons down from
 * 1290px. On the rail the names stay in the accessibility tree (CSS hides them
 * visually only) and show as tooltips. A phone gets AppTabBar instead, and in
 * wp-admin the WordPress menu does this job (WpSidebarSyncBridge).
 */
export function AppSidebar() {
  const boot = useBootPayload();
  const route = useRoute();
  const isRail = useMediaQuery(SHELL_RAIL);

  // Built per render, not at module load: translations are registered before
  // the bundle runs on WordPress, but a module-level __() would freeze
  // whatever locale data existed at import time.
  const GROUP_TITLES: Record<string, string> = {
    workspace: _x('Work', 'a section of the menu', 'minpin'),
    catalog: __('Catalog', 'minpin'),
    system: __('System', 'minpin'),
  };

  const menuGroups = buildMenuGroups(boot.routing.routeRegistry, boot.viewer.capabilities);
  const pending = usePendingBookings(menuGroups.some((group) => group.items.some((item) => item.moduleId === 'bookings')));
  const backLabel = __('Back to WordPress', 'minpin');
  const home = menuGroups.flatMap((group) => group.items).find((item) => item.moduleId === 'home');

  return (
    <nav className="app-sb" aria-label={__('Primary navigation', 'minpin')}>
      <div className="app-sb__hd">
        {home ? (
          <Link to={moduleStart(home)} className="app-brand" title={isRail ? home.label : undefined}>
            <BrandMark compact={isRail} />
            <span className="sr-only">. {__('Go to Overview', 'minpin')}</span>
          </Link>
        ) : (
          <span className="app-brand"><BrandMark compact={isRail} /></span>
        )}
      </div>

      <div className="app-sb__nav-body">
        {menuGroups.map(({ key: groupKey, items }) => (
          <div key={groupKey} className="app-sb__group">
            <div className="app-sb__group-title">{GROUP_TITLES[groupKey] ?? groupKey}</div>
            {items.map((item) => {
              const isActive = route?.module === item.moduleId;
              const waiting = item.moduleId === 'bookings' ? pending : 0;
              const waitingText = sprintf(_n('%d to confirm', '%d to confirm', waiting, 'minpin'), waiting);
              const IconComponent = ICON_MAP[item.icon] ?? IconLayoutGrid;
              return (
                <Link
                  key={item.moduleId}
                  to={moduleStart(item)}
                  className={`app-sb__item ${isActive ? 'active' : ''}`}
                  aria-current={isActive ? 'page' : undefined}
                  title={isRail ? (waiting > 0 ? `${item.label}, ${waitingText}` : item.label) : undefined}
                >
                  <span className="app-sb__icon" aria-hidden={true}>
                    <IconComponent size={18} />
                  </span>
                  <span className="app-sb__label">{item.label}</span>
                  {waiting > 0 && (
                    <span className="menu-count">
                      <span aria-hidden="true">{waiting > 99 ? '99+' : waiting}</span>
                      <span className="sr-only">, {waitingText}</span>
                    </span>
                  )}
                </Link>
              );
            })}
          </div>
        ))}
      </div>

      <div className="app-sb__ft">
        <ThemeSwitch />
        {boot.env.layoutMode === 'standalone' && boot.env.dashboardUrl && (
          <a className="app-sb__item app-sb__back" href={boot.env.dashboardUrl} title={isRail ? backLabel : undefined}>
            <span className="app-sb__icon" aria-hidden={true}>
              <IconArrowLeft size={18} />
            </span>
            <span className="app-sb__label">{backLabel}</span>
          </a>
        )}
      </div>
    </nav>
  );
}
