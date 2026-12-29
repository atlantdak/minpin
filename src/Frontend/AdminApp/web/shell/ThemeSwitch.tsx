// src/Frontend/AdminApp/web/shell/ThemeSwitch.tsx
import React, { useRef } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { useTheme, THEME_MODES, type ThemeMode } from '@web/hooks/useTheme';
import { IconContrast, IconSun, IconMoon } from '@web/components/ui/Icons';

export function themeLabel(mode: ThemeMode): string {
  switch (mode) {
    case 'auto': return __('System', 'minpin');
    case 'light': return __('Light', 'minpin');
    case 'dark': return __('Dark', 'minpin');
  }
}

export const THEME_ICONS: Record<ThemeMode, (props: { size?: number }) => React.ReactElement> = {
  auto: IconContrast,
  light: IconSun,
  dark: IconMoon,
};

let switchSeq = 0;

/**
 * Three-way theme control.
 *
 * Native radios, not buttons with `role="radio"`: the browser then gives us
 * roving focus, arrow-key navigation and the grouping announcement for free,
 * and there is no state to keep in sync by hand. The inputs are visually
 * hidden but focusable — `.theme-switch__input` styles the sibling label.
 *
 * "System" is offered as a first-class option rather than being implied by the
 * absence of a choice, because it IS the default and users need to be able to
 * get back to it.
 */
export function ThemeSwitch() {
  // Two switches can be on the page at once; radios sharing a name would be one group.
  const nameRef = useRef(`minpin-theme-${(switchSeq += 1)}`);
  const { mode, effective, setMode, isSaving } = useTheme();

  const groupLabel =
    mode === 'auto'
      ? sprintf(__('Color theme: system (currently %s)', 'minpin'), effective)
      : sprintf(__('Color theme: %s', 'minpin'), themeLabel(mode).toLowerCase());

  return (
    <div
      className="theme-switch"
      role="radiogroup"
      aria-label={groupLabel}
      data-saving={isSaving ? 'true' : undefined}
    >
      {THEME_MODES.map((value) => {
        const Icon = THEME_ICONS[value];
        return (
          <label key={value} className="theme-switch__opt" title={themeLabel(value)}>
            <input
              className="theme-switch__input"
              type="radio"
              name={nameRef.current}
              value={value}
              checked={mode === value}
              onChange={() => setMode(value)}
            />
            <span className="theme-switch__face" aria-hidden="true">
              <Icon size={14} />
            </span>
            <span className="theme-switch__text">{themeLabel(value)}</span>
          </label>
        );
      })}
    </div>
  );
}
