// Test harness for the settings screen: a real router, boot, notices and
// navigation guard around a fake API client. The test file mocks the settings
// query hooks with ./testSettingsQueries (TanStack hooks do not come up in
// this Preact test setup). Used by tests only.
import * as React from 'react';
import { render } from '@testing-library/preact';
import { z } from 'zod';
import { vi } from 'vitest';
import { RouterProvider, useRoute } from '@web/router/RouterProvider';
import { BootProvider } from '@web/providers/BootProvider';
import { RestClientProvider } from '@web/providers/RestClientProvider';
import { NoticesProvider } from '@web/providers/NoticesProvider';
import { DirtyNavigationProvider } from '@web/providers/DirtyNavigationContext';
import type { BootPayload } from '@core/types/boot-payload';
import type { RestClient } from '@core/api/restClient';
import type { SettingsGroupSchema, SettingsIndex, SettingsValues } from '@core/schemas/settings.schema';
import { SETTINGS_LIST_PARAMS } from '../routeParams';
import { makeField } from './testField';
import { resetFakeSettingsCache } from './testSettingsQueries';

const section = (fields: SettingsGroupSchema['sections'][number]['fields']) => [
  { id: 'main', label: 'Main', description: null, fields },
];

export const TEST_GROUPS: SettingsGroupSchema[] = [
  {
    id: 'booking',
    label: 'Booking',
    description: 'Confirmation, time slots, prices, time zone and date formats.',
    developer: false,
    sections: section([
      makeField({
        key: 'currency',
        type: 'select',
        label: 'Currency',
        options: [
          { value: 'USD', label: 'US Dollar', description: '$', group: null },
          { value: 'EUR', label: 'Euro', description: '€', group: null },
        ],
      }),
      makeField({ key: 'timezone', type: 'text', label: 'Time zone of your business' }),
    ]),
  },
  {
    id: 'emails',
    label: 'Customer emails',
    description: 'Which emails go out and what they say.',
    developer: false,
    sections: section([
      makeField({ key: 'admin_email', type: 'email', label: 'Admin email', read_only: true }),
      makeField({ key: 'from_email', type: 'email', label: 'From email', fallback: 'wordpress@example.test' }),
      makeField({ key: 'from_name', type: 'text', label: 'From name' }),
    ]),
  },
  {
    id: 'form',
    label: 'Booking form',
    description: 'Coupons and the form used on your website.',
    developer: false,
    sections: section([makeField({ key: 'allow_coupons', type: 'toggle', label: 'Let customers enter a coupon code' })]),
  },
  {
    id: 'developer',
    label: 'Developer',
    description: 'Trusted proxies for sites behind Cloudflare or a load balancer.',
    developer: true,
    sections: section([makeField({ key: 'trusted_proxies', type: 'list', label: 'Trusted proxies' })]),
  },
];

export const TEST_INDEX: SettingsIndex = {
  groups: TEST_GROUPS.map((g) => g.id),
  schema: TEST_GROUPS,
};

export const TEST_VALUES: Record<string, SettingsValues> = {
  booking: { currency: 'USD', timezone: 'UTC' },
  emails: { admin_email: 'owner@example.test', from_email: 'x', from_name: 'Acme' },
  form: { allow_coupons: true },
  developer: { trusted_proxies: [] },
};

const registry: BootPayload['routing']['routeRegistry'] = {
  home: {
    module: 'home', capability: 'c', menu: { label: 'Overview', icon: 'x', position: 1 },
    route: { defaultView: 'overview', supportedViews: ['overview'], supportedTabs: [], entityParam: null, aliases: [] },
  },
  settings: {
    module: 'settings', capability: 'c', menu: { label: 'Settings', icon: 'x', position: 90 },
    route: { defaultView: 'list', supportedViews: ['list'], supportedTabs: TEST_GROUPS.map((g) => g.id), entityParam: null, aliases: [] },
  },
} as unknown as BootPayload['routing']['routeRegistry'];

const schemas = {
  home: { overview: { params: z.object({}) } },
  settings: { list: { params: SETTINGS_LIST_PARAMS } },
};

function boot(capabilities: Record<string, boolean>): BootPayload {
  return {
    env: {
      pluginVersion: '1', layoutMode: 'embedded-wp-admin', restRoot: '/', nonce: 'n', assetsUrl: '/',
      adminUrl: '/wp-admin/admin.php', appBaseUrl: '/', dashboardUrl: '/wp-admin/', profileUrl: '/profile', logoutUrl: '/logout',
      locale: 'en_US', localeBcp47: 'en-US', timezone: 'UTC',
    },
    viewer: { currentUser: { id: 1, name: 'Owner', email: 'o@example.test' }, capabilities },
    userPreferences: {}, featureFlags: {}, settingsSummary: {},
    routing: {
      routeRegistry: registry,
      resolution: { kind: 'resolved', route: { module: 'settings', view: 'list', tab: null, entityId: null, params: {} } },
    },
  } as unknown as BootPayload;
}

/** Shows the router's current module and tab, so a test can see where it went. */
export function RouteProbe() {
  const route = useRoute();
  return <output data-testid="route">{route ? `${route.module}:${route.tab ?? ''}` : ''}</output>;
}

export interface ScreenOptions {
  tab?: string | null;
  /** Address parameters, e.g. the open email. */
  params?: Record<string, string>;
  capabilities?: Record<string, boolean>;
  values?: Record<string, SettingsValues>;
  /** The settings index GET /settings answers with (default TEST_INDEX). */
  index?: SettingsIndex;
  /** PUT handler; the default answers with the stored values merged with the changes. */
  put?: (path: string, body: SettingsValues) => Promise<unknown>;
  /** Client methods of a section with an API of its own. */
  client?: Partial<RestClient>;
}

export function renderSettingsScreen(ui: React.ReactElement, options: ScreenOptions = {}) {
  // Given values are used as is (a test may change what the server holds).
  const values: Record<string, SettingsValues> = options.values ?? JSON.parse(JSON.stringify(TEST_VALUES));
  const groupOf = (path: string) => decodeURIComponent(path.replace(/^\/settings\//, ''));
  const get = vi.fn(async (path: string) => {
    if (path === '/settings') return options.index ?? TEST_INDEX;
    return values[groupOf(path)] ?? {};
  });
  const put = vi.fn(
    options.put ??
      (async (path: string, body: SettingsValues) => {
        const id = groupOf(path);
        values[id] = { ...values[id], ...body };
        return values[id];
      }),
  );
  const client = { get, put, ...options.client } as unknown as RestClient;
  resetFakeSettingsCache();
  window.history.replaceState(null, '', '/wp-admin/admin.php?page=minpin&module=settings&view=list');
  const replaceSpy = vi.spyOn(window.history, 'replaceState');
  const initialRoute = { module: 'settings', view: 'list', tab: options.tab ?? null, entityId: null, params: options.params ?? {} };

  const utils = render(
    <BootProvider payload={boot(options.capabilities ?? { manage_options: true })}>
      <RestClientProvider client={client}>
        <NoticesProvider>
          <DirtyNavigationProvider>
            <RouterProvider registry={registry} schemas={schemas} initialRoute={initialRoute}>
              <RouteProbe />
              {ui}
            </RouterProvider>
          </DirtyNavigationProvider>
        </NoticesProvider>
      </RestClientProvider>
    </BootProvider>,
  );
  return { ...utils, get, put, values, replaceSpy };
}
