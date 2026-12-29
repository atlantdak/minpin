// src/Frontend/AdminApp/web/shell/AppShell.tsx
import React, { useEffect, useLayoutEffect, useRef, useState } from 'react';
import { __ } from '@wordpress/i18n';
import { BootProvider } from '@web/providers/BootProvider';
import { AssetsUrlProvider } from '@web/providers/AssetsUrlProvider';
import { ApiClientProvider } from '@web/providers/ApiClientProvider';
import { RestClientProvider } from '@web/providers/RestClientProvider';
import { QueryProvider } from '@web/providers/QueryProvider';
import { NoticesProvider } from '@web/providers/NoticesProvider';
import { PreferencesContext } from '@core/queries/usePreferences';
import { RouterProvider, useRoute } from '@web/router/RouterProvider';
import { DirtyNavigationProvider } from '@web/providers/DirtyNavigationContext';
import { useMediaQuery } from '@web/hooks/useMediaQuery';
import { useCan } from '@web/capabilities/useCan';
import { useIsScopedViewer } from '@web/capabilities/useScopedViewer';
import { useNewBookingPreload } from '@web/features/bookings/hooks/useNewBookingPreload';
import { ShellProvider } from './ShellProvider';
import { AppTopBar } from './AppTopBar';
import { AppSidebar } from './AppSidebar';
import { AppTabBar } from './AppTabBar';
import { SHELL_PHONE, WP_MENU } from './breakpoints';
import { WpSidebarSyncBridge } from '@web/host-integration/WpSidebarSyncBridge';
import { useViewportHeight } from './useViewportHeight';
import { SearchTrigger } from './command/SearchTrigger';
import { CommandPalette } from './command/CommandPalette';
import { ActivityBell } from './activity/ActivityBell';
import { ModuleRouter } from './ModuleRouter';
import { PageFooterProvider, PageFooterOutlet } from './PageFooterSlot';
import { TopBarCrumbsProvider } from './TopBarCrumbsSlot';
import { recoverResolution } from '@core/routing/recoverResolution';
import { AppErrorBoundary } from '@web/errors/AppErrorBoundary';
import type { Runtime } from '@web/bootstrap/createRuntime';
import type { AppRoute } from '@core/routing/AppRoute';

/** Target of the shell's skip link. */
const MAIN_ID = 'minpin-main';

function resolveInitialRoute(runtime: Runtime): AppRoute {
  // Recover hard-loaded unsupported views to the targeted module's default view
  // before falling back to home/overview.
  const res = recoverResolution(runtime.boot.routing.resolution, runtime.boot.routing.routeRegistry);
  if (res.kind === 'resolved') return res.route;
  return { module: 'home', view: 'overview', tab: null, entityId: null, params: {} };
}

/** Inner shell that holds the viewport-bound layout logic. */
function AppShellInner({
  layoutMode,
  descriptors,
}: {
  layoutMode: string;
  descriptors: Runtime['descriptors'];
}) {
  const appRef = useRef<HTMLDivElement>(null);
  const [commandPaletteOpen, setCommandPaletteOpen] = useState(false);
  const openCommandPalette = () => setCommandPaletteOpen(true);
  const closeCommandPalette = () => setCommandPaletteOpen(false);
  // Task 5: the bell needs minpin_read_bookings — same feed the backend gates on.
  // An employee without a branch gets an empty feed from the server (ActivityController::feedScope).
  const readsMany = useCan('minpin_read_location_bookings');
  const isScoped = useIsScopedViewer();
  const canSeeActivity = useCan('minpin_read_bookings') && (!isScoped || readsMany);
  const isPhone = useMediaQuery(SHELL_PHONE);
  const embedded = layoutMode === 'embedded-wp-admin';
  // The WordPress menu lists the same sections: one navigation on screen is enough.
  const wpMenu = useMediaQuery(WP_MENU) && embedded;

  useNewBookingPreload();
  useViewportHeight(appRef, layoutMode !== 'minimal-admin', embedded);

  // The scroller outlives the page inside it: a new page starts at its top.
  const route = useRoute();
  useLayoutEffect(() => {
    const scroller = appRef.current?.querySelector('.app-main__scroll');
    if (scroller) scroller.scrollTop = 0;
  }, [route?.module, route?.view, route?.entityId]);

  // WordPress marks its own wrapper (#wpbody) as the main region, with the
  // navigation inside it. One page has one main region: ours.
  useEffect(() => {
    const host = appRef.current?.closest('[role="main"]');
    if (!host) return undefined;
    host.removeAttribute('role');
    return () => host.setAttribute('role', 'main');
  }, []);

  // At its own address the app has no WordPress skip link, so it carries one. Focus is moved by hand rather
  // than by following the fragment, so the router never sees a URL change.
  const skipToMain = (e: React.MouseEvent<HTMLAnchorElement>) => {
    e.preventDefault();
    document.getElementById(MAIN_ID)?.focus();
  };

  return (
    <div className="minpin-app" data-layout={layoutMode} data-nav={wpMenu ? 'wordpress' : undefined} ref={appRef}>
      <a className="app-skip" href={`#${MAIN_ID}`} onClick={skipToMain}>
        {__('Skip to main content', 'minpin')}
      </a>
      <div className="app-card minpin-app-card">
        <div className="app-bd">
          {!isPhone && !wpMenu && <AppSidebar />}
          <main id={MAIN_ID} className="app-main" tabIndex={-1}>
            <AppTopBar
              themeInMenu={wpMenu}
              search={<SearchTrigger onClick={openCommandPalette} />}
              activity={canSeeActivity ? <ActivityBell /> : undefined}
            />
            <div className="app-main__scroll">
              <ModuleRouter descriptors={descriptors} />
            </div>
            <PageFooterOutlet />
          </main>
        </div>
        {isPhone && <AppTabBar />}
      </div>
      {embedded && <WpSidebarSyncBridge />}
      <CommandPalette open={commandPaletteOpen} onOpen={openCommandPalette} onClose={closeCommandPalette} />
    </div>
  );
}

export function AppShell({ runtime }: { runtime: Runtime }) {
  const initialRoute = resolveInitialRoute(runtime);

  return (
    <AppErrorBoundary>
      <BootProvider payload={runtime.boot}>
        <AssetsUrlProvider url={runtime.boot.env.assetsUrl}>
        <ApiClientProvider client={runtime.apiClient}>
          <RestClientProvider client={runtime.restClient}>
          <QueryProvider>
            <PreferencesContext.Provider
              value={{ initialData: runtime.boot.userPreferences, apiClient: runtime.apiClient }}
            >
            <NoticesProvider>
            <RouterProvider
              registry={runtime.routeRegistry}
              schemas={runtime.viewSchemaMap}
              initialRoute={initialRoute}
              appBaseUrl={runtime.boot.env.appBaseUrl}
            >
              <ShellProvider>
                {/* App-wide dirty-navigation guard: hoisted above the sidebar &
                    header so a Link click anywhere (not just inside a booking)
                    consults an active unsaved-changes guard. */}
                <DirtyNavigationProvider>
                <PageFooterProvider>
                <TopBarCrumbsProvider>
                  <AppShellInner
                    layoutMode={runtime.boot.env.layoutMode}
                    descriptors={runtime.descriptors}
                  />
                </TopBarCrumbsProvider>
                </PageFooterProvider>
                </DirtyNavigationProvider>
              </ShellProvider>
            </RouterProvider>
            </NoticesProvider>
            </PreferencesContext.Provider>
          </QueryProvider>
          </RestClientProvider>
        </ApiClientProvider>
        </AssetsUrlProvider>
      </BootProvider>
    </AppErrorBoundary>
  );
}
