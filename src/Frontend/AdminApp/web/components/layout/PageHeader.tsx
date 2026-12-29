// src/Frontend/AdminApp/web/components/layout/PageHeader.tsx
import React from 'react';
import { __ } from '@wordpress/i18n';
import { Link } from '@web/router/Link';
import { IconChevronRight, IconMoreHorizontal } from '@web/components/ui/Icons';
import { Button } from '@web/components/ui/Button';
import type { ButtonVariant } from '@web/components/ui/Button';
import { Menu, type MenuItem } from '@web/components/ui/Menu';
import { useMediaQuery } from '@web/hooks/useMediaQuery';
import { TopBarCrumbs } from '@web/shell/TopBarCrumbsSlot';
import { PhoneTitle } from './PhoneTitle';
import { SHELL_PHONE } from '@web/shell/breakpoints';
import type { AppRoutePatch } from '@core/routing/AppRoute';

// The page is named in the shell's top bar at every width. Phone: a back arrow
// instead of the ancestor trail, the subtitle beside or under the title, and
// secondary actions collapsed into a "More actions" menu. Global — every page
// using PageHeader gets this for free.

export interface Breadcrumb { label: string; to?: AppRoutePatch; }
export interface PageAction {
  id: string;
  label: string;
  onClick: () => void;
  disabled?: boolean;
  variant?: 'primary' | 'default' | 'danger' | 'subtle';
  icon?: React.ReactNode;
  /** Rendered as data-testid, so an action keeps its handle when it moves into the header. */
  testId?: string;
  /** Accessible name, when the visible label is not descriptive enough on its own. */
  ariaLabel?: string;
}

export interface PageHeaderProps {
  title: string;
  /** Shown inline right after the title (e.g. a status badge on a detail page). */
  badge?: React.ReactNode;
  subtitle?: string;
  breadcrumbs?: Breadcrumb[];
  primaryActions?: PageAction[];
  secondaryActions?: PageAction[];
  /** Rare or destructive actions: under "More actions" at every width. */
  moreActions?: PageAction[];
  /** Optional arbitrary content rendered at the far right of the action row */
  rightSlot?: React.ReactNode;
  /**
   * The page's own controls (search, filters, views). They share one row with
   * the actions, right under the top bar. On phone that row has room for the
   * primary action's icon only, so give it one.
   */
  toolbar?: React.ReactNode;
}

/** Map a primaryActions PageAction.variant to Button variant prop */
function toPrimaryVariant(v: PageAction['variant']): ButtonVariant {
  if (v === 'danger') return 'danger';
  if (v === 'default' || v === 'subtle') return 'outline';
  return 'primary';
}

/**
 * Map a secondaryActions PageAction.variant to Button variant prop.
 *
 * Secondary actions (e.g. a form's "Cancel") never default to the primary
 * (filled, brand-colored) button — that painted a header's Cancel button as
 * its main call to action. Only an explicit `danger` variant escapes the
 * outline treatment.
 */
function toSecondaryVariant(v: PageAction['variant']): ButtonVariant {
  if (v === 'danger') return 'danger';
  return 'outline';
}

export function PageHeader(props: PageHeaderProps) {
  const { title, badge, subtitle, breadcrumbs, primaryActions = [], secondaryActions = [], moreActions = [], rightSlot, toolbar } = props;
  const isPhone = useMediaQuery(SHELL_PHONE);

  const menuItems: MenuItem[] = [...(isPhone ? secondaryActions : []), ...moreActions].map((a, i, all) => ({
    id: a.id,
    label: a.label,
    icon: a.icon,
    destructive: a.variant === 'danger',
    dividerBefore: a.variant === 'danger' && all[i - 1]?.variant !== 'danger',
    disabled: a.disabled,
    onSelect: a.onClick,
  }));

  // The bar: the ancestor trail, then the title as the page's h1, then the
  // subtitle as muted text. A page with a status badge (booking detail) keeps
  // the subtitle next to the badge below. The row under the bar holds only
  // controls: toolbar on the left, actions on the right. With neither there is
  // no row, and content starts at once.
  //
  // The row is one tree for every width, so a tablet turned mid-search moves
  // the toolbar with CSS instead of remounting it — a typed search, its focus
  // and an open view name survive.
  const ancestors = breadcrumbs ? breadcrumbs.slice(0, -1) : [];
  const parent = ancestors[ancestors.length - 1];
  // Overview is one tap away in the tab bar: a page right under it is a start
  // page of its own section and needs no way back.
  const backTo = parent?.to && parent.to.module !== 'home' ? { label: parent.label, to: parent.to } : undefined;
  const statusLead = !toolbar && badge ? (
    <div className="page-hd__status">
      {badge}
      {subtitle && <span className="page-hd__subtitle">{subtitle}</span>}
    </div>
  ) : null;
  const barSubtitle = subtitle && !badge ? <span className="page-hd__meta">{subtitle}</span> : null;
  // Phone: search and filters need the row, so with a toolbar the menu moves up
  // into the bar. A menu alone is not worth a row either.
  const menuAlone = primaryActions.length === 0 && !rightSlot && !statusLead;
  const menuInBar = isPhone && menuItems.length > 0 && (!!toolbar || menuAlone);
  const hasActions = (!isPhone && secondaryActions.length > 0) || (menuItems.length > 0 && !menuInBar) || primaryActions.length > 0 || !!rightSlot;

  return (
    <>
      <TopBarCrumbs>
        {isPhone ? (
          <div className="page-hd__bar page-hd__bar--phone">
            <PhoneTitle
              title={title}
              meta={barSubtitle}
              back={backTo && { label: backTo.label, link: (props) => <Link to={backTo.to} {...props} /> }}
            />
            {menuInBar && moreMenu()}
          </div>
        ) : (
          <div className="page-hd__bar">
            <div className="page-hd__trail">
              {ancestors.length > 0 && (
                <nav className="page-hd__breadcrumbs" aria-label={__('Breadcrumb', 'minpin')}>
                  {ancestors.map((bc, i) => (
                    <React.Fragment key={i}>
                      {i > 0 && <IconChevronRight size={12} color="currentColor" className="page-hd__bc-sep" aria-hidden={true} />}
                      {bc.to ? (
                        <Link to={bc.to} className="page-hd__bc-link">{bc.label}</Link>
                      ) : (
                        <span className="page-hd__bc-current">{bc.label}</span>
                      )}
                    </React.Fragment>
                  ))}
                </nav>
              )}
              {ancestors.length > 0 && (
                <IconChevronRight size={12} color="currentColor" className="page-hd__bc-sep" aria-hidden={true} />
              )}
              <h1 className="page-hd__title page-hd__title--bar">{title}</h1>
            </div>
            {barSubtitle}
          </div>
        )}
      </TopBarCrumbs>
      {(statusLead || hasActions || toolbar) && (
        <div className="page-hd-block--row">
          {(statusLead || hasActions) && (
            <header className="page-hd">
              <div className="page-hd__main">
                {statusLead && <div className="page-hd__lead">{statusLead}</div>}
                {hasActions && renderActions()}
              </div>
            </header>
          )}
          {toolbar ? <div className="page-hd__toolbar">{toolbar}</div> : null}
        </div>
      )}
    </>
  );

  function moreMenu() {
    return (
      <Menu
        trigger={
          isPhone ? (
            <button type="button" className="btn btn--ghost btn--icon page-hd__more-btn" aria-label={__('More actions', 'minpin')}>
              <IconMoreHorizontal size={18} />
            </button>
          ) : (
            <Button variant="outline" size="control" iconOnly aria-label={__('More actions', 'minpin')}>
              <IconMoreHorizontal size={18} />
            </Button>
          )
        }
        items={menuItems}
        align="end"
        ariaLabel={__('More actions', 'minpin')}
      />
    );
  }

  function renderActions() {
    return (
          <div className="page-hd__actions">
            {/* Phone: secondary actions collapse into a "More actions" menu
                (below) instead of rendering as individual buttons. */}
            {!isPhone && secondaryActions.map((a) => (
              <Button
                key={a.id}
                variant={toSecondaryVariant(a.variant)}
                size="control"
                disabled={a.disabled}
                onClick={a.onClick}
                data-testid={a.testId}
                aria-label={a.ariaLabel}
              >
                {a.icon && <span className="btn__icon">{a.icon}</span>}
                {a.label}
              </Button>
            ))}
            {/* The More menu goes before the primary, which stays last. */}
            {!menuInBar && menuItems.length > 0 && moreMenu()}
            {/* B10: rightSlot rendered BEFORE primaryActions so [theme][+New] order is correct */}
            {rightSlot}
            {primaryActions.map((a) => {
              const iconOnly = isPhone && !!toolbar && !!a.icon;
              return (
                <Button
                  key={a.id}
                  variant={toPrimaryVariant(a.variant)}
                  size="control"
                  disabled={a.disabled}
                  onClick={a.onClick}
                  data-action={a.id}
                  data-icon-only={iconOnly || undefined}
                  aria-label={iconOnly ? a.label : undefined}
                >
                  {a.icon && <span className="btn__icon">{a.icon}</span>}
                  {!iconOnly && a.label}
                </Button>
              );
            })}
          </div>
    );
  }
}
