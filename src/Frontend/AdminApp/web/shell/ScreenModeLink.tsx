// ScreenModeLink.tsx — between the page in wp-admin and the app on the whole window.
import React from 'react';
import { __ } from '@wordpress/i18n';
import { useBootPayload } from '@web/providers/BootProvider';
import { useRoute } from '@web/router/RouterProvider';
import { IconMaximize, IconMinimize } from '@web/components/ui/Icons';

/** The screen that is open now, at the other address of the app. */
export function sameScreenAt(base: string, search: string): string {
  const url = new URL(base, window.location.href);
  new URLSearchParams(search).forEach((value, key) => {
    if (key !== 'page') url.searchParams.set(key, value);
  });
  return url.toString();
}

/** Nothing for those who have only one of the two: staff kept out of wp-admin, a site without the app's own address. */
export function ScreenModeLink({ className, iconOnly = false }: { className: string; iconOnly?: boolean }) {
  const { layoutMode, standaloneUrl, adminUrl } = useBootPayload().env;
  useRoute(); // the address below follows the screen
  const full = layoutMode === 'standalone';
  const base = full ? adminUrl && `${adminUrl}?page=minpin` : standaloneUrl;
  if (!base) return null;

  const label = full ? __('Exit full screen', 'minpin') : __('Full screen', 'minpin');
  const Icon = full ? IconMinimize : IconMaximize;
  return (
    <a
      className={className}
      href={sameScreenAt(base, window.location.search)}
      // Filters change the address without a new route.
      onClick={(e) => { e.currentTarget.href = sameScreenAt(base, window.location.search); }}
      aria-label={iconOnly ? label : undefined}
      title={iconOnly ? label : undefined}
    >
      <Icon size={18} />
      {!iconOnly && <span>{label}</span>}
    </a>
  );
}
