// Ctrl+S / ⌘S saves the open section, like the button of the save bar.
import { useEffect, useRef } from 'react';

export function useSaveShortcut(canSave: boolean, save: () => void): void {
  const latest = useRef({ canSave, save });
  latest.current = { canSave, save };
  useEffect(() => {
    const onKeyDown = (event: KeyboardEvent) => {
      // `code`, not `key`: on a Cyrillic layout the same key gives "ы".
      if (event.code !== 'KeyS' || !(event.metaKey || event.ctrlKey) || event.altKey || event.shiftKey) return;
      // Never the browser's "Save page as", even with nothing to save.
      event.preventDefault();
      if (event.repeat || !latest.current.canSave || document.querySelector('[role="dialog"][aria-modal="true"]')) return;
      latest.current.save();
    };
    window.addEventListener('keydown', onKeyDown);
    return () => window.removeEventListener('keydown', onKeyDown);
  }, []);
}
