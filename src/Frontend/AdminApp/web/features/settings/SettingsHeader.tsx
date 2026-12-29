// Header of the settings screen: the page's name in the top bar and the way
// back to the section list where that list is not on the screen.
//  - From 701px up the trail is driven by the route, not by the pane width —
//    the bar lives outside the `pane` container, so container rules cannot
//    reach it. A narrow pane hides the section list, so an in-page
//    "← Settings" link shows there (`set-nar-only`).
//  - Phone: the bar names the open section and carries the back arrow.
//  - The way back does not wait for the section schema: while it loads, or if
//    it fails, this is still the only one.
//  - A screen inside a section (one email): the section joins the trail
//    (a narrower bar keeps only it), and the phone's back arrow leads to it.
import * as React from 'react';
import { __ } from '@wordpress/i18n';
import type { SettingsGroupSchema } from '@core/schemas/settings.schema';
import { Link } from '@web/router/Link';
import { useBuildHref, useSetRoute } from '@web/router/RouterProvider';
import { IconArrowLeft, IconChevronRight } from '@web/components/ui/Icons';
import { useMediaQuery } from '@web/hooks/useMediaQuery';
import { TopBarCrumbs } from '@web/shell/TopBarCrumbsSlot';
import { PhoneTitle } from '@web/components/layout/PhoneTitle';
import { SHELL_PHONE } from '@web/shell/breakpoints';
import type { Subscreen } from './sectionRegistry';

export interface SettingsHeaderProps {
  group: SettingsGroupSchema | null;
  isIndex: boolean;
  subscreen?: Subscreen | null;
}

function Sep() {
  return <IconChevronRight size={12} color="currentColor" className="page-hd__bc-sep" aria-hidden={true} />;
}

export function SettingsHeader({ group, isIndex, subscreen = null }: SettingsHeaderProps) {
  const setRoute = useSetRoute();
  const buildHref = useBuildHref();
  const isPhone = useMediaQuery(SHELL_PHONE);
  const settings = __('Settings', 'minpin');
  const intro = __('How bookings, prices and emails work on your site.', 'minpin');

  // Back to the section list: the open group is remembered and keeps its
  // draft, so there is nothing to ask about — the guard is not involved.
  const plainClick = (go: () => void) => (event: React.MouseEvent<HTMLAnchorElement>) => {
    if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    go();
  };
  const backToList = plainClick(() => setRoute({ tab: null, params: {} }, { replace: true }));

  if (subscreen && group) {
    const section = { tab: group.id, params: {} };
    const toSection = plainClick(() => setRoute(section));
    if (isPhone) {
      return (
        <TopBarCrumbs>
          <div className="page-hd__bar page-hd__bar--phone">
            <PhoneTitle
              title={subscreen.title}
              back={{ label: group.label, link: (props) => <a href={buildHref(section)} onClick={toSection} {...props} /> }}
            />
          </div>
        </TopBarCrumbs>
      );
    }
    return (
      <TopBarCrumbs>
        <div className="page-hd__bar">
          <div className="page-hd__trail">
            <nav className="page-hd__breadcrumbs" aria-label={__('Breadcrumb', 'minpin')}>
              <span className="page-hd__bc-far">
                <Link to={{ module: 'home' }} className="page-hd__bc-link">
                  {__('Overview', 'minpin')}
                </Link>
                <Sep />
                <a className="page-hd__bc-link" href={buildHref({ tab: null, params: {} })} onClick={backToList}>
                  {settings}
                </a>
                <Sep />
              </span>
              <a className="page-hd__bc-link" href={buildHref(section)} onClick={toSection}>
                {group.label}
              </a>
            </nav>
            <Sep />
            <h1 className="page-hd__title page-hd__title--bar">{subscreen.title}</h1>
          </div>
        </div>
      </TopBarCrumbs>
    );
  }

  if (!isPhone) {
    return (
      <>
        <TopBarCrumbs>
          <div className="page-hd__bar">
            <div className="page-hd__trail">
            <nav className="page-hd__breadcrumbs" aria-label={__('Breadcrumb', 'minpin')}>
              <Link to={{ module: 'home' }} className="page-hd__bc-link">
                {__('Overview', 'minpin')}
              </Link>
            </nav>
            <Sep />
            <h1 className="page-hd__title page-hd__title--bar">{settings}</h1>
            </div>
            <span className="page-hd__meta">{intro}</span>
          </div>
        </TopBarCrumbs>
        {!isIndex && (
          <header className="page-hd set-nar-only">
            <nav
              className="page-hd__breadcrumbs page-hd__breadcrumbs--phone set-nar-only"
              aria-label={__('Back', 'minpin')}
            >
              <a className="page-hd__bc-link page-hd__bc-back" href={buildHref({ tab: null, params: {} })} onClick={backToList}>
                <IconArrowLeft size={14} aria-hidden={true} />
                {settings}
              </a>
            </nav>
          </header>
        )}
      </>
    );
  }

  return (
    <TopBarCrumbs>
      <div className="page-hd__bar page-hd__bar--phone">
        <PhoneTitle
          title={!isIndex && group ? group.label : settings}
          meta={<span className="page-hd__meta">{!isIndex && group ? group.description ?? '' : intro}</span>}
          back={isIndex ? undefined : { label: settings, link: (props) => <a href={buildHref({ tab: null, params: {} })} onClick={backToList} {...props} /> }}
        />
      </div>
    </TopBarCrumbs>
  );
}
