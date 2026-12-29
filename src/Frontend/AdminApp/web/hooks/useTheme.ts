// src/Frontend/AdminApp/web/hooks/useTheme.ts
/**
 * Theme selection — three states, not two.
 *
 *   auto  — the data-theme attribute is REMOVED from <html>, so the CSS
 *           `@media (prefers-color-scheme: dark)` block decides. This is the
 *           default and the most common state.
 *   light — data-theme="light" (also switches that media block off).
 *   dark  — data-theme="dark".
 *
 * The attribute lives on <html> (`document.documentElement`), because the CSS
 * contract scopes both dark blocks to `:root`. Putting it on <body> would
 * silently do nothing.
 *
 * The choice is stored in WordPress user meta (via /admin/preferences), not in
 * localStorage: one person opens this admin from several machines, and the
 * server must know the answer to set the attribute before the first paint.
 * PHP (ThemeAttribute) writes it into the <html> tag; this module keeps it in
 * sync while the SPA is running.
 */
import { useCallback, useEffect, useState } from 'react';
import { usePreferences, useMutatePreferences } from '@core/queries/usePreferences';
import type { ThemeMode } from '@core/schemas/preferences.schema';

export type { ThemeMode };

export const THEME_MODES: readonly ThemeMode[] = ['auto', 'light', 'dark'] as const;
export const DEFAULT_THEME_MODE: ThemeMode = 'auto';

const DARK_QUERY = '(prefers-color-scheme: dark)';

export function isThemeMode(value: unknown): value is ThemeMode {
  return typeof value === 'string' && (THEME_MODES as readonly string[]).includes(value);
}

/** Normalise anything read from storage/boot into a valid mode. */
export function toThemeMode(value: unknown): ThemeMode {
  return isThemeMode(value) ? value : DEFAULT_THEME_MODE;
}

/** Set for one frame around the flip; CSS keys `transition: none` off it. */
export const THEME_SHIFT_ATTR = 'data-theme-shift';

/**
 * Write the mode onto the root element. 'auto' REMOVES the attribute — setting
 * data-theme="light" for it would permanently disable the auto state.
 *
 * The write is wrapped in a transition freeze: without it every rule carrying
 * `transition: background .15s, color .15s` would cross-fade and the page would
 * smear from one palette to the other. Changing the theme is a state change,
 * not an animation — and people who asked the OS for reduced motion get the
 * same instant result as everyone else.
 */
export function applyThemeAttribute(
  mode: ThemeMode,
  root: Element | null = typeof document === 'undefined' ? null : document.documentElement,
): void {
  if (!root) return;

  const current = root.getAttribute('data-theme');
  const next = mode === 'auto' ? null : mode;
  if (current === next) return;

  root.setAttribute(THEME_SHIFT_ATTR, '');
  if (next === null) root.removeAttribute('data-theme');
  else root.setAttribute('data-theme', next);

  // Force style recalculation so the freeze is in effect for the paint that
  // applies the new palette, then release it on the next frame.
  void (root as HTMLElement).offsetWidth;
  releaseThemeShift(root);
}

function releaseThemeShift(root: Element): void {
  const release = () => root.removeAttribute(THEME_SHIFT_ATTR);
  if (typeof requestAnimationFrame === 'function') {
    requestAnimationFrame(() => requestAnimationFrame(release));
    return;
  }
  release();
}

/**
 * Which of the two palettes is actually showing. Only meaningful for labelling
 * the control — the rendering itself is done by CSS, not by this function.
 */
export function resolveEffectiveTheme(mode: ThemeMode): 'light' | 'dark' {
  if (mode !== 'auto') return mode;
  try {
    return window.matchMedia?.(DARK_QUERY).matches ? 'dark' : 'light';
  } catch {
    return 'light';
  }
}

/**
 * Apply the stored preference before React renders anything. Called from the
 * SPA entry point; PHP has normally set the attribute already, so this is a
 * no-op reconciliation that also covers hosts without the PHP filter.
 */
export function applyThemeFromPreferences(preferences: unknown): ThemeMode {
  const stored = (preferences as { theme?: unknown } | null | undefined)?.theme;
  const mode = toThemeMode(stored);
  applyThemeAttribute(mode);
  return mode;
}

export interface UseThemeResult {
  mode: ThemeMode;
  effective: 'light' | 'dark';
  setMode: (mode: ThemeMode) => void;
  isSaving: boolean;
}

export function useTheme(): UseThemeResult {
  const { data: prefs } = usePreferences();
  const { mutate, isPending } = useMutatePreferences();

  const mode = toThemeMode(prefs?.theme);
  const [effective, setEffective] = useState<'light' | 'dark'>(() => resolveEffectiveTheme(mode));

  // Keep <html> in agreement with the stored preference. Runs after the first
  // paint, but PHP already set the attribute, so nothing flashes; this only
  // matters when the user flips the switch during the session.
  useEffect(() => {
    applyThemeAttribute(mode);
    setEffective(resolveEffectiveTheme(mode));
  }, [mode]);

  // In 'auto' the OS can change under us. The CSS follows on its own; we only
  // need this to keep the control's label honest.
  useEffect(() => {
    if (mode !== 'auto') return undefined;
    let mql: MediaQueryList | null = null;
    try {
      mql = window.matchMedia?.(DARK_QUERY) ?? null;
    } catch {
      mql = null;
    }
    if (!mql?.addEventListener) return undefined;

    const onChange = () => setEffective(resolveEffectiveTheme('auto'));
    mql.addEventListener('change', onChange);
    return () => mql?.removeEventListener('change', onChange);
  }, [mode]);

  const setMode = useCallback(
    (next: ThemeMode) => {
      // Paint first, persist second: the switch must feel instant even if the
      // PATCH is slow, and useMutatePreferences rolls the cache back on error.
      applyThemeAttribute(next);
      setEffective(resolveEffectiveTheme(next));
      mutate({ theme: next });
    },
    [mutate],
  );

  return { mode, effective, setMode, isSaving: isPending };
}
