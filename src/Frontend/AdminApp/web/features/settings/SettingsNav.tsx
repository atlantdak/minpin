// The list of settings sections. Wide: a column beside the open section.
// Narrow (≤760px of the pane, CSS only): its own screen with big rows, a
// description and a chevron — see `.snav` in admin-spa.css.
import * as React from 'react';
import { __ } from '@wordpress/i18n';
import type { SettingsGroupSchema } from '@core/schemas/settings.schema';
import { useBuildHref, useSetRoute } from '@web/router/RouterProvider';
import { useDirtyNavigation } from '@web/providers/DirtyNavigationContext';
import { IconChevronRight } from '@web/components/ui/Icons';
import { ChangedDot } from './fields/FieldShell';
import { isAddonGroup, sectionModule } from './sectionRegistry';

export interface SettingsNavProps {
  groups: SettingsGroupSchema[];
  /** The group whose body is shown. */
  currentId: string;
  /** No section in the address: on a narrow pane the list is the screen. */
  isIndex: boolean;
  isDirty: (groupId: string) => boolean;
}

export function SettingsNav({ groups, currentId, isIndex, isDirty }: SettingsNavProps) {
  const setRoute = useSetRoute();
  const buildHref = useBuildHref();
  const { requestNavigation } = useDirtyNavigation();

  const regular = groups.filter((g) => !g.developer && !isAddonGroup(g.id));
  const addons = groups.filter((g) => !g.developer && isAddonGroup(g.id));
  const developer = groups.filter((g) => g.developer);
  const currentDirty = isDirty(currentId);
  const hasMuted = developer.length > 0;

  const open = (event: React.MouseEvent<HTMLAnchorElement>, id: string) => {
    if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    // Without the parameters of the section left behind (the open email).
    const to = { tab: id, params: {} };
    if (!isIndex && id === currentId) {
      // Already on this group's own screen: nothing to lose, so swap the
      // address in place instead of pushing a no-op history entry. From the
      // narrow index (isIndex) `currentId` is only a fallback for which
      // section's drafts are kept warm, not the screen actually shown — that
      // click always opens the section, so it must push (review fix 6).
      setRoute(to, { replace: true });
    } else if (!currentDirty) {
      // Other groups keep their drafts in memory; nothing to ask about.
      setRoute(to);
    } else {
      requestNavigation(() => setRoute(to));
    }
  };

  const item = (group: SettingsGroupSchema) => {
    const on = group.id === currentId;
    const Icon = sectionModule(group.id).icon;
    const className = ['snav__it', on ? 'is-on' : '', group.developer ? 'snav__it--muted' : ''].filter(Boolean).join(' ');
    return (
      <a
        key={group.id}
        className={className}
        href={buildHref({ tab: group.id, params: {} })}
        aria-current={on && !isIndex ? 'page' : undefined}
        onClick={(e) => open(e, group.id)}
      >
        <Icon size={18} />
        <span className="snav__txt">
          <span className="snav__l">{group.label}</span>
          {group.description ? <span className="snav__d">{group.description}</span> : null}
        </span>
        {isDirty(group.id) ? <ChangedDot /> : null}
        <IconChevronRight size={16} className="snav__chev" />
      </a>
    );
  };

  return (
    <nav className="snav" aria-label={__('Settings sections', 'minpin')}>
      <div className="snav__grp">{regular.map(item)}</div>
      {addons.length > 0 ? (
        <>
          <span className="snav__sep" aria-hidden="true" />
          <div className="snav__grp" role="group" aria-label={__('Settings of add-ons', 'minpin')}>
            {addons.map(item)}
          </div>
        </>
      ) : null}
      {hasMuted ? <span className="snav__sep" aria-hidden="true" /> : null}
      {hasMuted ? (
        <div className="snav__grp snav__grp--muted">
          {developer.map(item)}
        </div>
      ) : null}
    </nav>
  );
}
