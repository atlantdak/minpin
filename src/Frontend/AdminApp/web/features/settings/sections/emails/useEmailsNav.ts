// Moving between the screens of "Customer emails" (the list, one email, the
// design). They share one draft, so nothing is asked about unsaved changes:
// the route is set directly, not through Link and its guard.
import type * as React from 'react';
import type { AppRoutePatch } from '@core/routing/AppRoute';
import { useBuildHref, useSetRoute } from '@web/router/RouterProvider';
import type { EmailBlock } from '../../routeParams';

export interface EmailsLinkProps {
  href: string;
  onClick: (event: React.MouseEvent<HTMLAnchorElement>) => void;
}

export interface DesignOptions {
  /** The Style tab. */
  panel?: 'style';
  /** Not a step for the Back button. */
  replace?: boolean;
}

export interface EmailsNav {
  openList: () => void;
  openEmail: (key: string) => void;
  openDesign: (block?: EmailBlock, preview?: string, options?: DesignOptions) => void;
  /** The same as props of a real link. */
  listLink: () => EmailsLinkProps;
  emailLink: (key: string) => EmailsLinkProps;
  designLink: (block?: EmailBlock, preview?: string) => EmailsLinkProps;
}

/** id of the link that opens an email from the list. */
export const editLinkId = (key: string) => `em-edit-${key}`;
/** id of the link that opens the design from the list. */
export const DESIGN_LINK_ID = 'em-open-design';

const to = (params: Record<string, string>): AppRoutePatch => ({ tab: 'emails', params });
const toDesign = (block?: EmailBlock, preview?: string, panel?: 'style') =>
  to({ design: '1', ...(block ? { block } : {}), ...(panel ? { panel } : {}), ...(preview ? { preview } : {}) });

export function useEmailsNav(): EmailsNav {
  const setRoute = useSetRoute();
  const buildHref = useBuildHref();

  const link = (patch: AppRoutePatch): EmailsLinkProps => ({
    href: buildHref(patch),
    onClick: (event) => {
      if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
      event.preventDefault();
      setRoute(patch);
    },
  });

  return {
    openList: () => setRoute(to({})),
    openEmail: (key) => setRoute(to({ email: key })),
    openDesign: (block, preview, { panel, replace } = {}) => setRoute(toDesign(block, preview, panel), { replace }),
    listLink: () => link(to({})),
    emailLink: (key) => link(to({ email: key })),
    designLink: (block, preview) => link(toDesign(block, preview)),
  };
}
