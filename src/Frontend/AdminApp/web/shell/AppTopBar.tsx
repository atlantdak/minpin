// src/Frontend/AdminApp/web/shell/AppTopBar.tsx
import React from 'react';
import { BrandIcon } from '@web/components/ui/BrandMark';
import { useMediaQuery } from '@web/hooks/useMediaQuery';
import { SHELL_PHONE } from './breakpoints';
import { UserMenu } from './UserMenu';
import { ScreenModeLink } from './ScreenModeLink';
import { useTopBarCrumbsOutlet } from './TopBarCrumbsSlot';

export interface AppTopBarProps {
  /** The ⌘K search trigger. */
  search?: React.ReactNode;
  /** The activity bell. */
  activity?: React.ReactNode;
  /** The sidebar with the theme switch is not on screen. */
  themeInMenu?: boolean;
}

/**
 * The top bar, one for every width. It lives inside `.app-main`, above
 * `.app-main__scroll`, so it never scrolls with the page content.
 *
 * Left: the page's name, portaled in by the page itself (PageHeader /
 * SettingsHeader via TopBarCrumbs). Right: search, bell, full screen, account menu.
 *
 * Phone (<= 700px, CSS): the mascot stands at the left edge unless the page
 * put a back arrow there; search shrinks to an icon; the account menu gives
 * way to the "More" sheet of the tab bar, which holds the same entries. A tap
 * on the bar itself scrolls the page to its start, as phones do; it is a
 * shortcut for the finger, not a control, so it has no button role or look.
 */
export function AppTopBar({ search, activity, themeInMenu }: AppTopBarProps) {
  const setCrumbsOutlet = useTopBarCrumbsOutlet();
  const isPhone = useMediaQuery(SHELL_PHONE);
  const barRef = React.useRef<HTMLDivElement>(null);
  // A DOM listener: the page's name is a portal, its React events never pass through this component.
  React.useEffect(() => {
    const bar = barRef.current;
    if (!isPhone || !bar) return;
    const scrollToStart = (e: MouseEvent) => {
      if ((e.target as Element).closest('a, button')) return;
      const still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
      bar.parentElement?.querySelector('.app-main__scroll')?.scrollTo({ top: 0, behavior: still ? 'auto' : 'smooth' });
    };
    bar.addEventListener('click', scrollToStart);
    return () => bar.removeEventListener('click', scrollToStart);
  }, [isPhone]);
  return (
    <div ref={barRef} className="app-tb">
      <span className="app-tb__mascot"><BrandIcon /></span>
      <div className="app-tb__left" ref={setCrumbsOutlet} />
      <div className="app-tb__right">
        {search}
        {activity}
        {!isPhone && <ScreenModeLink className="activity-bell__trigger" iconOnly />}
        <UserMenu theme={themeInMenu} />
      </div>
    </div>
  );
}
