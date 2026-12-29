// src/Frontend/AdminApp/web/components/overlay/useBackToClose.ts
import { useEffect, useRef } from 'react';

const MARK = 'minpinOverlay';

/** True while the current history entry is the one an open overlay added. */
export const isOverlayEntry = (): boolean => window.history.state?.[MARK] === true;

/**
 * Lets the browser's Back button close an overlay instead of leaving the page.
 * Opening adds a history entry with the same address; closing any other way
 * takes it back. A link followed from the overlay should replace that entry
 * (see isOverlayEntry).
 */
export function useBackToClose(active: boolean, onClose: () => void): void {
  const closeRef = useRef(onClose);
  closeRef.current = onClose;

  useEffect(() => {
    if (!active) return undefined;
    window.history.pushState({ [MARK]: true }, '');
    const onPop = () => closeRef.current();
    window.addEventListener('popstate', onPop);
    return () => {
      window.removeEventListener('popstate', onPop);
      if (isOverlayEntry()) window.history.back();
    };
  }, [active]);
}
