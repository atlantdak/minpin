// src/Frontend/AdminApp/web/shell/command/SearchTrigger.tsx
//
// The button that opens the command palette. Purely presentational:
// AppShell.tsx owns the palette's open state and passes `onClick` here — this
// component never touches it directly, and doesn't own the ⌘K shortcut
// either (CommandPalette.tsx does, so it works from anywhere on the screen,
// not just while this button has focus).
//
// Looks like a search field with a keyboard hint; on phone CSS leaves only the
// icon, and the text stays as the button's accessible name.

import React from 'react';
import { __ } from '@wordpress/i18n';
import { IconSearch } from '@web/components/ui/Icons';

/** True on macOS/iOS — decides between the "⌘K" and "Ctrl K" hint. */
function isApplePlatform(): boolean {
  if (typeof navigator === 'undefined') return false;
  const platform = navigator.platform || navigator.userAgent || '';
  return /Mac|iPhone|iPad|iPod/.test(platform);
}

export function SearchTrigger({ onClick }: { onClick: () => void }) {
  return (
    <button type="button" className="search-trigger" 
      // Safari does not focus a clicked button, and the palette gives focus back to what had it.
      onClick={(e) => { e.currentTarget.focus(); onClick(); }}
    >
      <IconSearch size={18} className="search-trigger__icon" />
      <span className="search-trigger__text">{__('Search or jump to…', 'minpin')}</span>
      <kbd aria-hidden="true">{isApplePlatform() ? '⌘K' : 'Ctrl K'}</kbd>
    </button>
  );
}
