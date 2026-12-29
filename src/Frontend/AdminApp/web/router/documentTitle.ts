// src/Frontend/AdminApp/web/router/documentTitle.ts
//
// The browser tab title per route: "<Screen label> ‹ <site name> — WordPress"
// — the site half is WordPress's own suffix, kept as is; only the screen
// label at the front changes as the SPA navigates. Small and self-contained
// on purpose (review fix 10): one pure formatter, one thin hook that calls it.
import { useEffect, useRef } from 'react';

/**
 * Builds the tab title for `screenLabel`, keeping whatever came after the
 * first "‹" in `currentTitle` (the site name and WordPress's own suffix,
 * e.g. "‹ My Site — WordPress"). Falls back to a bare "WordPress" suffix
 * when the current title carries no "‹" to split on (unexpected, but never
 * worth crashing the tab title over).
 */
export function formatDocumentTitle(screenLabel: string, currentTitle: string): string {
  const idx = currentTitle.indexOf('‹');
  const sitePart = idx >= 0 ? currentTitle.slice(idx) : '‹ WordPress';
  return `${screenLabel} ${sitePart}`;
}

/**
 * Sets `document.title` to `screenLabel` while it is given (and truthy),
 * capturing the page's own initial title once — before this hook's first
 * write — so the site name/suffix survive every later route change.
 * `null`/`undefined` leaves the title untouched (a loading screen with no
 * label yet, say).
 */
export function useDocumentTitle(screenLabel: string | null | undefined): void {
  const initialTitleRef = useRef<string | null>(null);

  useEffect(() => {
    if (!screenLabel) return;
    if (initialTitleRef.current === null) {
      initialTitleRef.current = document.title;
    }
    document.title = formatDocumentTitle(screenLabel, initialTitleRef.current);
  }, [screenLabel]);
}
