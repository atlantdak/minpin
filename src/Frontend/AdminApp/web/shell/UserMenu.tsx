// src/Frontend/AdminApp/web/shell/UserMenu.tsx
import React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { useBootPayload } from '@web/providers/BootProvider';
import { Menu } from '@web/components/ui/Menu';
import { IconCheck, IconChevronDown } from '@web/components/ui/Icons';
import { THEME_MODES, useTheme } from '@web/hooks/useTheme';
import { themeLabel, THEME_ICONS } from './ThemeSwitch';

/**
 * Pure: "Jane Doe" -> "JD", a single word -> its first two letters, empty -> "?".
 * Exported for the unit test; not meant to be imported elsewhere.
 */
export function initialsFor(name: string): string {
  const words = name.trim().split(/\s+/).filter(Boolean);
  if (words.length === 0) return '?';
  if (words.length === 1) return words[0].slice(0, 2).toUpperCase();
  return (words[0][0] + words[words.length - 1][0]).toUpperCase();
}

/**
 * The account menu in the top bar: avatar + name + chevron, opening a menu with
 * the viewer's name/email and links to their profile and to log out.
 * It also holds the theme when the sidebar with the switch is not on screen (`theme`).
 * CSS hides the name where the bar is short; on a phone the same items live in
 * the tab bar's "More" sheet. The button's name holds the visible one, so voice
 * control finds it by what is on screen; the initials are drawn by CSS, so they
 * are no part of the button's text.
 */
export function UserMenu({ theme = false }: { theme?: boolean }) {
  const boot = useBootPayload();
  const { mode, setMode } = useTheme();
  const { name, email } = boot.viewer.currentUser;

  return (
    <Menu
      ariaLabel={__('Account menu', 'minpin')}
      align="end"
      trigger={
        <button type="button" className="user-menu__trigger" aria-label={sprintf(/* translators: %s: name of the signed-in person. */ __('Account menu, %s', 'minpin'), name)}>
          <span className="user-menu__avatar" aria-hidden="true" data-initials={initialsFor(name)} />
          <span className="user-menu__name">{name}</span>
          <IconChevronDown size={14} className="user-menu__chevron" />
        </button>
      }
      header={
        <>
          <div className="menu__header-name">{name}</div>
          <div className="menu__header-email">{email}</div>
        </>
      }
      items={[
        ...(theme ? THEME_MODES.map((value, i) => {
          const Icon = value === mode ? IconCheck : THEME_ICONS[value];
          return {
            id: `theme-${value}`,
            groupLabel: i === 0 ? __('Theme', 'minpin') : undefined,
            icon: <Icon size={16} />,
            label: <>{themeLabel(value)}{value === mode && <span className="sr-only">, {__('selected', 'minpin')}</span>}</>,
            onSelect: () => setMode(value),
          };
        }) : []),
        { id: 'profile', label: __('Your profile', 'minpin'), href: boot.env.profileUrl, dividerBefore: theme },
        {
          id: 'logout',
          label: __('Log out', 'minpin'),
          href: boot.env.logoutUrl,
        },
      ]}
    />
  );
}
