// src/Frontend/AdminApp/web/shell/useViewportHeight.ts
import { useLayoutEffect } from 'react';

/** Below this the app keeps its height and the document scrolls instead. */
const MIN_HEIGHT = 240;
/** On <body> in wp-admin: notices leave the app less than that, so the page itself has to scroll (EmbeddedScreen.php). */
const PAGE_SCROLLS = 'minpin-page-scrolls';
/** A shorter visible part of the page than this is a browser bar, not a keyboard. */
const KEYBOARD_MIN = 120;

/**
 * Fits the app to the part of the window that is really visible: under any
 * WordPress notice above it and above the on-screen keyboard.
 *
 * With the keyboard open the element carries `data-keyboard` (CSS then hides
 * the tab bar) and `--keyboard-inset`, the height the keyboard covers — for
 * `position: fixed` sheets, which know nothing about it.
 */
export function useViewportHeight(ref: { current: HTMLElement | null }, enabled: boolean, embedded = false): void {
  useLayoutEffect(() => {
    const el = ref.current;
    if (!enabled || !el) return;
    const viewport = window.visualViewport ?? null;

    function update() {
      if (!el) return;
      // Pinch-zoom also shrinks the visual viewport; the layout must not follow it.
      const zoomed = viewport !== null && Math.abs(viewport.scale - 1) > 0.01;
      const visible = viewport !== null && !zoomed ? viewport.height : window.innerHeight;
      const covered = Math.max(0, Math.round(window.innerHeight - visible));
      const keyboard = covered > KEYBOARD_MIN;
      const opened = keyboard && !el.hasAttribute('data-keyboard');

      el.toggleAttribute('data-keyboard', keyboard);
      el.style.setProperty('--keyboard-inset', `${keyboard ? covered : 0}px`);
      const bar = embedded ? document.getElementById('wpadminbar')?.offsetHeight ?? 0 : 0;
      // From the start of its block, not of the page: in wp-admin that block sticks while the menu scrolls.
      const block = embedded ? document.getElementById('wpbody-content') : null;
      const top = block
        ? el.getBoundingClientRect().top - block.getBoundingClientRect().top + bar
        : el.getBoundingClientRect().top + window.scrollY;
      const fits = Math.floor(visible - top);
      el.style.height = `${Math.max(MIN_HEIGHT, fits)}px`;
      document.body.classList.toggle(PAGE_SCROLLS, embedded && !keyboard && fits < MIN_HEIGHT);
      // Override the default min-height so the inline height takes effect.
      el.style.minHeight = '0';

      if (opened) {
        // The field was scrolled into view for the old, taller page.
        const field = document.activeElement;
        if (field instanceof HTMLElement && el.contains(field)) field.scrollIntoView({ block: 'nearest' });
      }
    }

    // Run once after paint (notices may shift the top offset).
    const raf = requestAnimationFrame(update);
    window.addEventListener('resize', update);
    viewport?.addEventListener('resize', update);

    // Also when WordPress chrome (a notice being dismissed) changes the layout
    // without a window resize.
    let observer: ResizeObserver | null = null;
    if (typeof ResizeObserver !== 'undefined') {
      observer = new ResizeObserver(update);
      observer.observe(document.body);
      const wpContent = document.getElementById('wpcontent');
      if (wpContent) observer.observe(wpContent);
    }

    return () => {
      cancelAnimationFrame(raf);
      window.removeEventListener('resize', update);
      viewport?.removeEventListener('resize', update);
      observer?.disconnect();
      document.body.classList.remove(PAGE_SCROLLS);
    };
  }, [ref, enabled, embedded]);
}
