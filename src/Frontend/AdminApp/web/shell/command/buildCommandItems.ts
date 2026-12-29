// src/Frontend/AdminApp/web/shell/command/buildCommandItems.ts
//
// Pure, network-free building blocks for the command palette (⌘K, Task 3):
// - buildPageAndActionItems(): "Pages" (+ module tabs) and "Actions" sections,
//   read from the same source as the sidebar (web/shell/menuItems.ts) and
//   filtered to what the viewer can actually open.
// - filterAndRankItems(): local, case-insensitive filter + rank for those.
// - buildBookingShortcutItem(): the "#16" / "16" -> "Open booking #16" jump.
// - buildBookingResultItem() / buildCustomerResultItem(): shape a remote
//   search hit (bookings / customers) into a navigable CommandItem.
//
// Nothing here calls the network or reads React state — CommandPalette.tsx
// owns the remote fetching and wires these together.

import { __, sprintf } from '@wordpress/i18n';
import type { RouteEntry } from '@core/types/boot-payload';
import type { AppRoutePatch } from '@core/routing/AppRoute';
import { buildMenuItems } from '@web/shell/menuItems';
import { siteClock } from '@core/time/siteClock';

export type CommandItemGroup = 'pages' | 'actions' | 'bookings' | 'customers';
export type CommandItemKind = 'page' | 'tab' | 'action' | 'booking' | 'customer';

export interface CommandItem {
  /** Stable, unique across a single render — used as both React key and DOM id. */
  id: string;
  kind: CommandItemKind;
  group: CommandItemGroup;
  label: string;
  /** Muted text on the right of the row (e.g. a date, an email). */
  hint?: string;
  /** Present for page/tab/action items — used by filterAndRankItems' module-id match. */
  moduleId?: string;
  /** Registry dashicon slug (page/tab/action items only) — resolved via menuItems.ICON_MAP. */
  icon?: string;
  route: AppRoutePatch;
}

// ─── Pages + Actions (local, capability-filtered) ───────────────────────────

/**
 * Humanises a tab id ("payment-methods", "general") into "Payment Methods" /
 * "General" for the "Settings › Payment Methods"-style tab items. Fallback
 * only: a registry entry's `route.tabLabels` names the tab when it has one.
 */
export function humaniseTabId(tabId: string): string {
  return tabId
    .split(/[-_]+/)
    .filter(Boolean)
    .map((word) => word.charAt(0).toUpperCase() + word.slice(1))
    .join(' ');
}

/**
 * Product-language "new" action label per module (spec: bookings "New
 * booking", services/employees/locations/coupons "Add …", customers "Add
 * customer"). A module missing here never gets an action item even if its
 * registry entry supports a `new` view — this is the exhaustive list the
 * brief names, not every possible module.
 *
 * Thunks, not plain strings: built at call time (inside buildPageAndActionItems,
 * itself called during render) so translations registered before the bundle
 * runs are picked up — a module-load-time __() would freeze whatever locale
 * data happened to exist at import time (see AppSidebar.tsx's own note).
 */
const ACTION_LABELS: Record<string, () => string> = {
  bookings:  () => __('New booking', 'minpin'),
  services:  () => __('Add service', 'minpin'),
  employees: () => __('Add employee', 'minpin'),
  locations: () => __('Add location', 'minpin'),
  coupons:   () => __('Add coupon', 'minpin'),
  customers: () => __('Add customer', 'minpin'),
};

/**
 * Where opening the module is not enough to create in it: bookings open with a read
 * capability, and a viewer with a restricted booking scope may not add employees
 * (useIsScopedViewer; EmployeesController answers 403).
 */
export function mayCreate(moduleId: string, capabilities: Record<string, boolean>, scoped: boolean): boolean {
  if (moduleId === 'bookings') return Boolean(capabilities['minpin_manage_bookings']);
  if (moduleId === 'employees') return !scoped;
  return true;
}

export interface BuildPageAndActionItemsArgs {
  routeRegistry: Record<string, RouteEntry>;
  capabilities: Record<string, boolean>;
  /** Boot `viewer.scoped`: the server restricts the viewer's booking scope. */
  scoped: boolean;
}

/**
 * "Pages" (+ module tabs) and "Actions" sections. Reads the same ordered,
 * grouped list the sidebar renders (web/shell/menuItems.ts): the modules the
 * viewer can open. An action also needs the right to create (`mayCreate`).
 */
export function buildPageAndActionItems({ routeRegistry, capabilities, scoped }: BuildPageAndActionItemsArgs): CommandItem[] {
  const visible = buildMenuItems(routeRegistry, capabilities);

  const pages: CommandItem[] = [];
  for (const item of visible) {
    pages.push({
      id: `page:${item.moduleId}`,
      kind: 'page',
      group: 'pages',
      label: item.label,
      moduleId: item.moduleId,
      icon: item.icon,
      route: { module: item.moduleId, view: item.defaultView, tab: null, entityId: null, params: {} },
    });
    for (const tabId of item.supportedTabs) {
      pages.push({
        id: `tab:${item.moduleId}:${tabId}`,
        kind: 'tab',
        group: 'pages',
        label: sprintf(__('%1$s › %2$s', 'minpin'), item.label, item.tabLabels[tabId] ?? humaniseTabId(tabId)),
        moduleId: item.moduleId,
        icon: item.icon,
        route: { module: item.moduleId, view: item.defaultView, tab: tabId, entityId: null, params: {} },
      });
    }
  }

  const actions: CommandItem[] = visible
    .filter((item) => item.supportedViews.includes('new') && ACTION_LABELS[item.moduleId] && mayCreate(item.moduleId, capabilities, scoped))
    .map((item) => ({
      id: `action:${item.moduleId}`,
      kind: 'action' as const,
      group: 'actions' as const,
      label: ACTION_LABELS[item.moduleId](),
      moduleId: item.moduleId,
      icon: item.icon,
      route: { module: item.moduleId, view: 'new', tab: null, entityId: null, params: {} },
    }));

  return [...pages, ...actions];
}

/**
 * Local filter + rank for Pages/Actions: case-insensitive; a label
 * starting with the query ranks above one that merely contains it; also
 * matches the module id (so typing "empl" finds Employees even though the
 * label starts with "E", not "empl" — module-id match catches abbreviations
 * the label match would miss, e.g. "svc" style ids). An empty query returns
 * the list unchanged (sidebar order) — the palette's own "empty query" rule.
 */
export function filterAndRankItems(items: CommandItem[], query: string): CommandItem[] {
  const q = query.trim().toLowerCase();
  if (!q) return items;

  const rank = (item: CommandItem): number =>
    item.label.toLowerCase().startsWith(q) ? 0 : 1;

  return items
    .filter((item) => {
      const label = item.label.toLowerCase();
      const moduleId = item.moduleId?.toLowerCase() ?? '';
      return label.includes(q) || moduleId.includes(q);
    })
    .map((item, index) => ({ item, index }))
    // .sort is a stable sort (ES2019+); the explicit index tiebreaker just
    // makes that guarantee visible rather than relying on engine behaviour.
    .sort((a, b) => rank(a.item) - rank(b.item) || a.index - b.index)
    .map(({ item }) => item);
}

// ─── Bookings: numeric shortcut + remote result shaping ─────────────────────

const BOOKING_NUMBER_RE = /^#?(\d+)$/;

/**
 * "16" or "#16" -> "Open booking #16", first in the Bookings group, local
 * (no network). Gated on the same cap + minimum length as the remote
 * bookings search (spec: query trimmed length >= 2, minpin_read_bookings).
 */
export function buildBookingShortcutItem(
  query: string,
  capabilities: Record<string, boolean>,
): CommandItem | null {
  if (!capabilities['minpin_read_bookings']) return null;
  const trimmed = query.trim();
  if (trimmed.length < 2) return null;
  const match = BOOKING_NUMBER_RE.exec(trimmed);
  if (!match) return null;
  const id = Number(match[1]);
  return {
    id: `booking-shortcut:${id}`,
    kind: 'booking',
    group: 'bookings',
    label: sprintf(__('Open booking #%d', 'minpin'), id),
    route: { module: 'bookings', view: 'detail', tab: null, entityId: id, params: {} },
  };
}

/** Minimal shape buildBookingResultItem needs from a /bookings search hit. */
export interface BookingSearchResult {
  id: number;
  customer?: { name?: string | null } | null;
  reservations?: Array<{ start_gmt?: string | null }>;
}

/**
 * Formats an ISO instant in the site's own timezone/locale (never a raw
 * offset or UTC instant — Global Constraints' dates rule): "Sun, 31 May, 11:00".
 * Returns undefined for a missing/invalid instant so the row simply omits the hint.
 */
export function formatBookingWhen(
  iso: string | null | undefined,
  timezone: string,
  locale: string,
): string | undefined {
  if (!iso) return undefined;
  const date = new Date(iso);
  if (Number.isNaN(date.getTime())) return undefined;
  try {
    const day = new Intl.DateTimeFormat(locale, { weekday: 'short', day: 'numeric', month: 'short', timeZone: timezone }).format(date);
    return `${day}, ${siteClock(iso, timezone) ?? ''}`;
  } catch {
    return undefined;
  }
}

/** "#16 · James Lopez" with hint "Sun, 31 May, 11:00" -> booking detail. */
export function buildBookingResultItem(
  booking: BookingSearchResult,
  timezone: string,
  locale: string,
): CommandItem {
  const name = booking.customer?.name || __('(no customer)', 'minpin');
  const earliest = [...(booking.reservations ?? [])].sort((a, b) =>
    (a.start_gmt ?? '').localeCompare(b.start_gmt ?? ''),
  )[0];
  return {
    id: `booking:${booking.id}`,
    kind: 'booking',
    group: 'bookings',
    label: sprintf(__('#%1$d · %2$s', 'minpin'), booking.id, name),
    hint: formatBookingWhen(earliest?.start_gmt, timezone, locale),
    route: { module: 'bookings', view: 'detail', tab: null, entityId: booking.id, params: {} },
  };
}

// ─── Customers: remote result shaping ───────────────────────────────────────

/** Minimal shape buildCustomerResultItem needs from a /customers search hit. */
export interface CustomerSearchResult {
  id: number;
  name: string;
  email?: string | null;
}

/**
 * Routes to `customers/detail` only when the registry's customers entry
 * declares `detail` among its supportedViews (it does not yet — a later task
 * adds it); otherwise falls back to `customers/list` with `params: { q }`,
 * the same pattern CustomerSnapshotCard.tsx already uses. Never links to a
 * view the registry does not declare.
 */
export function buildCustomerResultItem(
  customer: CustomerSearchResult,
  routeRegistry: Record<string, RouteEntry>,
): CommandItem {
  const supportsDetail = routeRegistry.customers?.route.supportedViews.includes('detail') ?? false;
  const route: AppRoutePatch = supportsDetail
    ? { module: 'customers', view: 'detail', tab: null, entityId: customer.id, params: {} }
    : { module: 'customers', view: 'list', tab: null, entityId: null, params: { q: customer.email || customer.name } };
  return {
    id: `customer:${customer.id}`,
    kind: 'customer',
    group: 'customers',
    label: customer.name,
    // The number tells customers without an email apart, erased ones above all.
    hint: customer.email || `#${customer.id}`,
    route,
  };
}
