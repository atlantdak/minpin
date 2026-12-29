// src/Frontend/AdminApp/web/router/Link.tsx
import React from 'react';
import type { AppRoutePatch } from '@core/routing/AppRoute';
import { useSetRoute, useBuildHref } from './RouterProvider';
import { useDirtyNavigation } from '@web/providers/DirtyNavigationContext';

interface LinkProps extends React.AnchorHTMLAttributes<HTMLAnchorElement> {
  to: AppRoutePatch;
  replace?: boolean;
}

export function Link({ to, replace, onClick, children, ...rest }: LinkProps) {
  const setRoute = useSetRoute();
  const buildHref = useBuildHref();
  const { requestNavigation } = useDirtyNavigation();

  // buildHref is cheap and current-route-aware; no memo (inline `to` literals
  // would defeat it anyway).
  const href = buildHref(to);

  const handleClick: React.MouseEventHandler<HTMLAnchorElement> = (e) => {
    if (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    e.preventDefault();
    // Route through the dirty-nav guard: when an unsaved-changes guard is active
    // it can defer/cancel the navigation; otherwise this proceeds immediately.
    requestNavigation(() => setRoute(to, { replace }));
    onClick?.(e);
  };

  return <a href={href} onClick={handleClick} {...rest}>{children}</a>;
}
