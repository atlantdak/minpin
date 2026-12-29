// src/Frontend/AdminApp/web/shell/menuItems.ts
//
// Shared menu-building logic: turns `boot.routing.routeRegistry` into the
// ordered, grouped list of navigable modules. Extracted out of AppSidebar.tsx
// so the sidebar and the command palette's "Pages" section can never
// drift apart — both read the same list, in the same order.
//
// Only modules the viewer may open are returned (owner decision, 2026-11): the
// registry the server sends lists every module, and the capability check here is
// the same one ModuleRouter applies to a direct address. This only hides links —
// the REST controllers are the access boundary.

import type React from 'react';
import type { RouteEntry } from '@core/types/boot-payload';
import type { AppRoute } from '@core/routing/AppRoute';
import { SCHEDULED_STATUSES } from '@web/features/bookings/filters/bookingPresets';
import { mayOpen } from '@web/capabilities/useCanOpenModule';
import {
  IconBell,
  IconLayoutGrid,
  IconCalendar,
  IconCalendarClock,
  IconChartBar,
  IconClipboardList,
  IconCreditCard,
  IconMapPin,
  IconSettings,
  IconTag,
  IconTicket,
  IconUser,
  IconUsers,
} from '@web/components/ui/Icons';

export interface MenuItem {
  moduleId: string;
  label: string;
  icon: string;
  group: string;
  position: number;
  /** The module's registry default view — where its menu item always leads. */
  defaultView: string;
  capability: string;
  supportedViews: string[];
  supportedTabs: string[];
  /** Display name per tab id from the registry; `{}` when the entry has none. */
  tabLabels: Record<string, string>;
  /** True when the registry entry is `menu.hidden` — no sidebar/WP menu row. */
  hidden: boolean;
}

/**
 * Where a menu entry leads. A full route, not a module patch: inside the same
 * module a patch keeps the current view and entity, so "Bookings" on a booking
 * detail went nowhere.
 */
export function moduleStart(item: Pick<MenuItem, 'moduleId' | 'defaultView'>): AppRoute {
  // Bookings open on what is ahead, not on everything ever booked (the "Upcoming" tab of the list).
  const params: Record<string, string> = item.moduleId === 'bookings'
    ? { when: 'upcoming', status: SCHEDULED_STATUSES.join(',') }
    : {};
  return { module: item.moduleId, view: item.defaultView, tab: null, entityId: null, params };
}

export interface MenuGroup {
  key: string;
  items: MenuItem[];
}

/** Product groups, in menu order. Registry `menu.group` values. */
export const GROUP_ORDER = ['workspace', 'catalog', 'system'];

export const ICON_MAP: Record<string, React.ComponentType<{ size?: number; color?: string }>> = {
  'dashicons-dashboard':      IconLayoutGrid,
  'dashicons-calendar':       IconCalendar,
  'dashicons-id-alt':         IconUser,
  'dashicons-money-alt':      IconCreditCard,
  'dashicons-chart-bar':      IconChartBar,
  'dashicons-tag':            IconTag,
  'dashicons-groups':         IconUsers,
  'dashicons-location':       IconMapPin,
  'dashicons-calendar-alt':   IconCalendarClock,
  'dashicons-tickets-alt':    IconTicket,
  'dashicons-admin-settings': IconSettings,
  'dashicons-bell':           IconBell,
  'dashicons-list-view':      IconClipboardList,
};

function mapEntriesToItems(
  routeRegistry: Record<string, RouteEntry>,
  capabilities: Record<string, boolean>,
): MenuItem[] {
  return Object.values(routeRegistry).filter((entry) => mayOpen(entry.capability, capabilities)).map((entry) => ({
    moduleId: entry.module,
    label: entry.menu.label,
    icon: entry.menu.icon,
    group: entry.menu.group ?? 'workspace',
    position: entry.menu.position,
    defaultView: entry.route.defaultView,
    capability: entry.capability,
    supportedViews: entry.route.supportedViews,
    supportedTabs: entry.route.supportedTabs,
    tabLabels: entry.route.tabLabels ?? {},
    hidden: entry.menu.hidden ?? false,
  }));
}

/**
 * Groups + orders an already-built item list: known groups first (workspace,
 * catalog, system), each sorted by `menu.position`; any group the shell
 * doesn't recognise (an add-on's) still gets a place after the known ones,
 * ordered by its own first item's position. A group with no items after
 * filtering is dropped entirely.
 */
function groupAndOrder(items: MenuItem[]): MenuGroup[] {
  const groups: Record<string, MenuItem[]> = {};
  for (const item of items) {
    (groups[item.group] ??= []).push(item);
  }
  for (const g of Object.keys(groups)) {
    groups[g].sort((a, b) => a.position - b.position);
  }

  const extraGroups = Object.keys(groups)
    .filter((g) => !GROUP_ORDER.includes(g))
    .sort((a, b) => groups[a][0].position - groups[b][0].position);
  const groupKeys = [...GROUP_ORDER.filter((g) => groups[g]), ...extraGroups];

  return groupKeys.map((key) => ({ key, items: groups[key] }));
}

/**
 * Builds the ordered, grouped menu from the route registry, for the sidebar
 * and the WordPress admin menu. Drops entries with `menu.hidden` — a module
 * can have a route without a visible menu item (e.g. the notifications
 * bell's "See all" destination). The command palette does NOT go through
 * this: it uses `buildMenuItems` below, which keeps hidden entries reachable.
 */
export function buildMenuGroups(
  routeRegistry: Record<string, RouteEntry>,
  capabilities: Record<string, boolean>,
): MenuGroup[] {
  return groupAndOrder(mapEntriesToItems(routeRegistry, capabilities).filter((item) => !item.hidden));
}

/**
 * Flat, sidebar-ordered list — used by the command palette's "Pages"
 * section. Unlike `buildMenuGroups`, this keeps `menu.hidden` entries: a
 * hidden module still has no place in the sidebar or WP admin menu, but the
 * whole point of the command palette is to reach things that aren't one
 * click away, so it stays searchable there.
 */
export function buildMenuItems(
  routeRegistry: Record<string, RouteEntry>,
  capabilities: Record<string, boolean>,
): MenuItem[] {
  return groupAndOrder(mapEntriesToItems(routeRegistry, capabilities)).flatMap((g) => g.items);
}
