// src/Frontend/AdminApp/web/shell/command/CommandPalette.tsx
//
// The ⌘K command palette: find any admin page, action, booking or
// customer from one place. Built on Dialog (Task 1 — a bottom sheet on
// phone) with a combobox input on top and a grouped, keyboard-navigable
// listbox below.
//
// This component OWNS the global ⌘K/Ctrl+K shortcut (BookingsSearchField no
// longer does — see its own comment) so it works from anywhere on the MinPin
// screen, not just while some particular field has focus. `open`/`onOpen`/
// `onClose` are still controlled by the parent (AppShell.tsx), matching every
// other overlay in this codebase (ConfirmDialog, HardDeleteDialog, Popover).
//
// Remote search (Bookings/Customers) does not go through TanStack Query: this
// codebase's own tests document that QueryClientProvider does not reliably
// come up under the preact/compat alias used everywhere else (see
// AppShell.test.tsx's and ThemeSwitch.test.tsx's comments), so every other
// query hook in this codebase is tested by mocking '@tanstack/react-query'
// directly rather than mounting a real client — awkward for a component that
// needs two independent, debounced, cancellable searches at once. A small
// local hook (useDebouncedSearch below) keyed by a request-id ref gives the
// same practical behaviour ("previous request aborted" — its result is
// simply discarded once a newer one is in flight) without that friction;
// restClient itself has no AbortController support to hand a real one down to.

import React, { useEffect, useMemo, useRef, useState } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { Dialog } from '@web/components/overlay/Dialog';
import { isOverlayEntry, useBackToClose } from '@web/components/overlay/useBackToClose';
import { useMediaQuery } from '@web/hooks/useMediaQuery';
import { SHELL_PHONE } from '@web/shell/breakpoints';
import { mayOpen } from '@web/capabilities/useCanOpenModule';
import { useIsScopedViewer } from '@web/capabilities/useScopedViewer';
import { useBootPayload } from '@web/providers/BootProvider';
import { useSetRoute } from '@web/router/RouterProvider';
import { useDirtyNavigation } from '@web/providers/DirtyNavigationContext';
import { useRestClient } from '@web/providers/RestClientProvider';
import { useDebouncedValue } from '@/hooks/useDebouncedValue';
import {
  IconLayoutGrid,
  IconPlus,
  IconCalendar,
  IconUser,
  IconSearch,
  IconX,
} from '@web/components/ui/Icons';
import { ICON_MAP } from '@web/shell/menuItems';
import {
  buildPageAndActionItems,
  filterAndRankItems,
  buildBookingShortcutItem,
  buildBookingResultItem,
  buildCustomerResultItem,
  type CommandItem,
} from './buildCommandItems';
import { BookingEntitySchema } from '@core/schemas/booking.schema';
import { CustomerEntitySchema } from '@core/schemas/customer.schema';
import type { RestClient } from '@core/api/restClient';

const DEBOUNCE_MS = 250;

// ─── Remote search: small local hook (see file header for why not react-query) ─

interface SearchState<T> {
  status: 'idle' | 'loading' | 'success' | 'error';
  data: T[];
}

const IDLE: SearchState<never> = { status: 'idle', data: [] };

function useDebouncedSearch<T>(
  enabled: boolean,
  query: string,
  run: (query: string) => Promise<T[]>,
): SearchState<T> {
  const [state, setState] = useState<SearchState<T>>(IDLE);
  const requestIdRef = useRef(0);
  const runRef = useRef(run);
  runRef.current = run;

  useEffect(() => {
    if (!enabled) {
      setState(IDLE);
      return;
    }
    const id = (requestIdRef.current += 1);
    setState({ status: 'loading', data: [] });
    runRef
      .current(query)
      .then((data) => {
        // A newer request has since started — this one's result is stale, discard it
        // (the practical equivalent of "aborting" it: restClient has no AbortController).
        if (requestIdRef.current === id) setState({ status: 'success', data });
      })
      .catch(() => {
        if (requestIdRef.current === id) setState({ status: 'error', data: [] });
      });
  }, [enabled, query]);

  return state;
}

async function searchBookings(client: RestClient, query: string) {
  const qs = new URLSearchParams({ search: query, per_page: '5' }).toString();
  const raw = await client.get<unknown[]>(`/bookings?${qs}`);
  return raw.map((row) => BookingEntitySchema.parse(row));
}

async function searchCustomers(client: RestClient, query: string) {
  const qs = new URLSearchParams({ search: query, per_page: '5' }).toString();
  const raw = await client.get<unknown[]>(`/customers?${qs}`);
  return raw.map((row) => CustomerEntitySchema.parse(row));
}

// ─── Icons ───────────────────────────────────────────────────────────────

function optionIcon(item: CommandItem): React.ComponentType<{ size?: number }> {
  if (item.kind === 'page' || item.kind === 'tab') return ICON_MAP[item.icon ?? ''] ?? IconLayoutGrid;
  if (item.kind === 'action') return IconPlus;
  if (item.kind === 'customer') return IconUser;
  return IconCalendar; // 'booking'
}

// ─── Component ───────────────────────────────────────────────────────────

export interface CommandPaletteProps {
  open: boolean;
  onOpen: () => void;
  onClose: () => void;
}

const LISTBOX_ID = 'minpin-cmdk-listbox';
const optionDomId = (item: CommandItem) => `minpin-cmdk-opt-${item.id}`;

export function CommandPalette({ open, onOpen, onClose }: CommandPaletteProps) {
  const boot = useBootPayload();
  const setRoute = useSetRoute();
  const { requestNavigation } = useDirtyNavigation();
  const client = useRestClient();
  const inputRef = useRef<HTMLInputElement>(null);
  const [query, setQuery] = useState('');
  const [activeIndex, setActiveIndex] = useState(0);
  const debouncedQuery = useDebouncedValue(query.trim(), DEBOUNCE_MS);

  // The palette owns the global shortcut (moved out of BookingsSearchField):
  // it works anywhere on the screen, toggling open/closed either way.
  useEffect(() => {
    function onKeyDown(e: KeyboardEvent) {
      if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        // WordPress has a palette on the same keys; its button in the admin bar still opens it.
        e.stopImmediatePropagation();
        if (open) onClose();
        else onOpen();
      }
    }
    window.addEventListener('keydown', onKeyDown, true);
    return () => window.removeEventListener('keydown', onKeyDown, true);
  }, [open, onOpen, onClose]);

  useBackToClose(useMediaQuery(SHELL_PHONE) && open, onClose);

  // Start fresh every time the palette opens.
  useEffect(() => {
    if (!open) {
      setQuery('');
      setActiveIndex(0);
    }
  }, [open]);

  useEffect(() => {
    setActiveIndex(0);
  }, [query]);

  const capabilities = boot.viewer.capabilities;
  const canReadBookings = Boolean(capabilities['minpin_read_bookings']);
  // The capability behind the list differs by role: a branch manager reads only their customers.
  const customersEntry = boot.routing.routeRegistry.customers;
  const canOpenCustomers = customersEntry !== undefined && mayOpen(customersEntry.capability, capabilities);

  const scoped = useIsScopedViewer();
  const localItems = useMemo(
    () => buildPageAndActionItems({ routeRegistry: boot.routing.routeRegistry, capabilities, scoped }),
    [boot.routing.routeRegistry, capabilities, scoped],
  );
  const filteredLocal = useMemo(() => filterAndRankItems(localItems, query), [localItems, query]);
  const pageItems = filteredLocal.filter((i) => i.group === 'pages');
  const actionItems = filteredLocal.filter((i) => i.group === 'actions');

  const trimmed = query.trim();
  // Gated on the DEBOUNCED value, not the raw one: enabling the moment the
  // 2nd character lands would fire a request with whatever (possibly empty,
  // possibly stale) debouncedQuery hadn't caught up to yet.
  const showRemote = debouncedQuery.length >= 2;
  const bookingsEnabled = open && showRemote && canReadBookings;
  const customersEnabled = open && showRemote && canOpenCustomers;

  const bookingsSearch = useDebouncedSearch(bookingsEnabled, debouncedQuery, (q) => searchBookings(client, q));
  const customersSearch = useDebouncedSearch(customersEnabled, debouncedQuery, (q) => searchCustomers(client, q));

  const bookingShortcut = useMemo(
    () => buildBookingShortcutItem(query, capabilities),
    [query, capabilities],
  );
  const locale = boot.env.localeBcp47 ?? 'en-US';
  const bookingResultItems = useMemo(
    () => bookingsSearch.data.map((b) => buildBookingResultItem(b, boot.env.timezone, locale)),
    [bookingsSearch.data, boot.env.timezone, locale],
  );
  const customerResultItems = useMemo(
    () => customersSearch.data.map((c) => buildCustomerResultItem(c, boot.routing.routeRegistry)),
    [customersSearch.data, boot.routing.routeRegistry],
  );

  // The numeric shortcut is local/instant and does NOT wait for the debounced
  // remote fetch — only the "Searching…"/error status lines below it do.
  const bookingsGroupItems: CommandItem[] = bookingShortcut
    ? [bookingShortcut, ...bookingResultItems]
    : bookingResultItems;

  const bookingsStatus = bookingsEnabled ? bookingsSearch.status : 'idle';
  const customersStatus = customersEnabled ? customersSearch.status : 'idle';

  const showBookingsGroup = bookingsGroupItems.length > 0 || bookingsStatus === 'loading' || bookingsStatus === 'error';
  const showCustomersGroup = customerResultItems.length > 0 || customersStatus === 'loading' || customersStatus === 'error';

  const navigable: CommandItem[] = [
    ...pageItems,
    ...actionItems,
    ...(showBookingsGroup ? bookingsGroupItems : []),
    ...(showCustomersGroup ? customerResultItems : []),
  ];

  const effectiveActiveIndex = navigable.length === 0 ? -1 : Math.min(activeIndex, navigable.length - 1);
  const activeItem = effectiveActiveIndex >= 0 ? navigable[effectiveActiveIndex] : undefined;

  const anySearching = bookingsStatus === 'loading' || customersStatus === 'loading';
  const showGlobalEmpty =
    trimmed.length > 0 && !anySearching && pageItems.length === 0 && actionItems.length === 0
    && !showBookingsGroup && !showCustomersGroup;

  function selectItem(item: CommandItem) {
    onClose();
    // Through the unsaved-changes guard, like every Link: a screen with
    // unsaved edits may ask first, or keep the viewer where they are.
    requestNavigation(() => setRoute(item.route, { replace: isOverlayEntry() }));
  }

  function handleInputKeyDown(e: React.KeyboardEvent<HTMLInputElement>) {
    if (e.key === 'ArrowDown') {
      e.preventDefault();
      setActiveIndex((prev) => {
        if (!navigable.length) return 0;
        const base = Math.min(prev, navigable.length - 1);
        return (base + 1) % navigable.length;
      });
    } else if (e.key === 'ArrowUp') {
      e.preventDefault();
      setActiveIndex((prev) => {
        if (!navigable.length) return 0;
        const base = Math.min(prev, navigable.length - 1);
        return (base - 1 + navigable.length) % navigable.length;
      });
    } else if (e.key === 'Enter') {
      e.preventDefault();
      if (activeItem) selectItem(activeItem);
    }
    // Escape: intentionally left to bubble — Dialog's own focus trap already
    // closes on Escape (see useFocusTrap's onEscape={onClose} in Dialog.tsx).
  }

  function renderOption(item: CommandItem) {
    const Icon = optionIcon(item);
    const isActive = item.id === activeItem?.id;
    return (
      <li
        key={item.id}
        id={optionDomId(item)}
        role="option"
        aria-selected={isActive}
        className={`cmdk__option${isActive ? ' cmdk__option--active' : ''}`}
        onMouseEnter={() => setActiveIndex(navigable.findIndex((n) => n.id === item.id))}
        onClick={() => selectItem(item)}
      >
        <span className="cmdk__option-icon" aria-hidden="true"><Icon size={16} /></span>
        <span className="cmdk__option-label">{item.label}</span>
        {item.hint && <span className="cmdk__option-hint">{item.hint}</span>}
      </li>
    );
  }

  function renderGroup(title: string, items: CommandItem[], statusNode?: React.ReactNode) {
    if (items.length === 0 && !statusNode) return null;
    return (
      <React.Fragment>
        <li role="presentation" className="cmdk__group-title">{title}</li>
        {items.map(renderOption)}
        {statusNode && <li role="presentation" className="cmdk__status">{statusNode}</li>}
      </React.Fragment>
    );
  }

  return (
    <Dialog
      open={open}
      onClose={onClose}
      title={__('Search', 'minpin')}
      initialFocusRef={inputRef}
      variant="palette"
    >
      <div className="cmdk">
        <div className="cmdk__input-row">
          <IconSearch size={18} className="cmdk__input-icon" />
          <input
            ref={inputRef}
            type="text"
            role="combobox"
            className="cmdk__input"
            placeholder={__('Search or jump to…', 'minpin')}
            aria-expanded={true}
            aria-controls={LISTBOX_ID}
            aria-activedescendant={activeItem ? optionDomId(activeItem) : undefined}
            aria-autocomplete="list"
            value={query}
            onInput={(e) => setQuery((e.target as HTMLInputElement).value)}
            onKeyDown={handleInputKeyDown}
          />
          <button type="button" className="dialog__close" aria-label={__('Close search', 'minpin')} onClick={onClose}>
            <IconX size={18} />
          </button>
        </div>
        <ul id={LISTBOX_ID} role="listbox" aria-label={__('Command palette results', 'minpin')} className="cmdk__list">
          {showGlobalEmpty && (
            <li role="presentation" className="cmdk__status">
              {sprintf(__('No matches for "%s"', 'minpin'), trimmed)}
            </li>
          )}
          {!showGlobalEmpty && renderGroup(__('Pages', 'minpin'), pageItems)}
          {!showGlobalEmpty && renderGroup(__('Actions', 'minpin'), actionItems)}
          {!showGlobalEmpty && showBookingsGroup && renderGroup(
            __('Bookings', 'minpin'),
            bookingsGroupItems,
            bookingsStatus === 'loading'
              ? __('Searching…', 'minpin')
              : bookingsStatus === 'error'
                ? __("Couldn't load results", 'minpin')
                : undefined,
          )}
          {!showGlobalEmpty && showCustomersGroup && renderGroup(
            __('Customers', 'minpin'),
            customerResultItems,
            customersStatus === 'loading'
              ? __('Searching…', 'minpin')
              : customersStatus === 'error'
                ? __("Couldn't load results", 'minpin')
                : undefined,
          )}
        </ul>
      </div>
    </Dialog>
  );
}
